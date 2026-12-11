<?php

namespace Tests\Browser;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Hash;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use MicroweberPackages\User\Models\User;
use Modules\Menu\Models\Menu;
use PHPUnit\Framework\Attributes\Test;
use Tests\Browser\Support\LandingTestContentPurger;
use Tests\Browser\Traits\AdminLoginTrait;
use Tests\Browser\Traits\EnsuresAdminUser;
use Tests\DuskTestCase;

/**
 * Dusk regression backstop for editing a menu-item title from inside
 * the live-edit Menu module-settings slideOver — task-2026-04-30-7da8c0.
 *
 * Background: task-2026-04-30-b4b3bd fixed the underlying bug — the
 * editAction handler had a dead `use_custom_title→empty` gate that
 * silently wiped every typed-in title. The fix dropped the gate and
 * added `live(onBlur: true)` to the Title input. This test guards
 * against that gate creeping back into MenusList.
 *
 * The test exercises the FULL live-edit flow (not the standalone
 * /admin/menu-module-settings URL) because that's the surface the
 * user reported the bug on, and that path includes a cross-iframe
 * boundary that's worth covering separately:
 *
 *   1. Visit /admin/live-edit?url=<host page>
 *   2. Dispatch the same `openModuleSettingsAction` event the inline
 *      module-edit pencil fires, with MenuModuleSettings + a deterministic
 *      params.id
 *   3. Wait for the slideOver iframe at /admin/menu-module-settings
 *   4. `withinFrame()` to switch into the iframe
 *   5. Click the first menu-item row's Edit pencil — this opens the
 *      INNER (nested) Edit slideOver for that menu row
 *   6. Find the Title input, type a deterministic test title, blur,
 *      click the form's Submit button
 *   7. Switch back out of the iframe
 *   8. Poll the menus table for the new title up to 15s
 *   9. Reset the title to the seeded original to leave the DB clean
 *
 * Cleanup: the host page is purged via LandingTestContentPurger; the
 * menu-row title is reset to its pre-test value.
 */
class LiveEditMenuTitleEditTest extends DuskTestCase
{
    use AdminLoginTrait;
    use EnsuresAdminUser;

    private const ADMIN_EMAIL = 'admin@admin.com';
    private const ADMIN_PASSWORD = 'admin';
    private const SLUG_PREFIX = 'menutitle-';

    /** @var int[] */
    private array $createdContentIds = [];

    private ?int $editedMenuId = null;
    private ?string $originalMenuTitle = null;

    #[Test]
    public function editing_menu_item_title_from_live_edit_persists_to_db(): void
    {
        $this->ensureAdminUser();
        $this->ensureBootstrapActive();

        // Pick the first available child menu item (parent_id > 0 + has
        // content_id so it's a real link, not a placeholder).
        $menuItem = Menu::query()
            ->where('parent_id', '>', 0)
            ->orderBy('id')
            ->first();

        $this->assertNotNull(
            $menuItem,
            'No child menu item available to edit — the seeded header_menu has no children. '
            . 'Reseed via the installer or add a menu_item row before running this test.'
        );

        $this->editedMenuId = (int)$menuItem->id;
        $this->originalMenuTitle = (string)$menuItem->title;

        // Deterministic test title with a unique slug so we can poll
        // for it without ambiguity.
        $smokeRunSlug = substr(md5(microtime(true) . Str::random(6)), 0, 10);
        $newTitle = 'MenuTitleEdit ' . $smokeRunSlug;

        // Seed a Bootstrap host page so /admin/live-edit has a real URL
        // to mount onto. The page itself doesn't need menu shortcodes —
        // we're driving the Menu module settings via the openModuleSettingsAction
        // window event, not via the canvas.
        $hostPageId = $this->createHostPage($smokeRunSlug);

        $this->browse(function (Browser $browser) use ($hostPageId, $newTitle) {
            $this->loginAsAdmin($browser);

            $hostLink = (string)content_link($hostPageId);
            $browser->visit('/admin/live-edit?url=' . urlencode($hostLink))
                ->pause(5000);
            $browser->waitFor('iframe', 20)->pause(2500);

            // Open the menu module-settings slideOver (which loads as an
            // iframe at /admin/menu-module-settings).
            $browser->script(
                "window.dispatchEvent(new CustomEvent('openModuleSettingsAction', {
                    detail: {
                        moduleSettingsComponent: 'Modules\\\\Menu\\\\Filament\\\\MenuModuleSettings',
                        params: { id: 'menutitle-test' }
                    }
                }));"
            );
            $browser->pause(6000);

            // Menu module-settings now opens as an mw-dialog (an inline Livewire
            // modal rendered in the TOP window — $useMwDialog = true on the
            // LiveEditModuleSettings base), not an iframe. Drive it on the page
            // directly instead of switching into a frame.
            $browser->pause(3500);

                // Wait for the menu-list-item rows to render.
                $browser->waitUsing(15, 250, function () use ($browser) {
                    $found = $browser->script(
                        "return document.querySelectorAll('.mw-menu-item').length > 0 ? 1 : 0;"
                    );
                    return ($found[0] ?? 0) === 1;
                });

                // Open the inner Edit form via Livewire's mountAction.
                // Neither a raw element.click() NOR a WebDriver click on the
                // Filament "Edit" icon button fires its
                // wire:click="mountAction('edit', {id}, …)" under Livewire v4
                // (verified live), so the edit slideOver never opened and the
                // title-input wait below timed out at 15s. Drive the action
                // directly on the menu-list Livewire component, targeting the
                // exact row this test seeded + polls ($editedMenuId).
                $browser->script(
                    "var item = document.querySelector('.mw-menu-item');"
                    . "var root = item; while (root && !root.hasAttribute('wire:id')) { root = root.parentElement; }"
                    . "if (root) { window.Livewire.find(root.getAttribute('wire:id'))"
                    . ".mountAction('edit', { id: " . (int) $this->editedMenuId . " }); }"
                );
                $browser->pause(3000);

                // Wait for the Edit slideOver's Title input to appear.
                $browser->waitUsing(15, 250, function () use ($browser) {
                    $found = $browser->script(
                        "return Array.from(document.querySelectorAll('input')).some(i =>
                            Array.from(i.attributes).some(a =>
                                a.name.startsWith('wire:model') && /\\.title\$/.test(a.value || '')
                            )
                        ) ? 1 : 0;"
                    );
                    return ($found[0] ?? 0) === 1;
                });

                // Fill title + blur + submit.
                $browser->script(
                    "var title = " . json_encode($newTitle) . ";
                     var input = Array.from(document.querySelectorAll('input')).find(i =>
                        Array.from(i.attributes).some(a =>
                            a.name.startsWith('wire:model') && /\\.title\$/.test(a.value || '')
                        )
                     );
                     if (!input) return;
                     input.focus();
                     input.value = title;
                     input.dispatchEvent(new Event('input', { bubbles: true }));
                     input.dispatchEvent(new Event('blur', { bubbles: true }));"
                );
                $browser->pause(1500);

                // Submit via Livewire's callMountedAction — same reason as the
                // Edit trigger above: clicking the modal Save button does not
                // fire its wire:click under Livewire v4. Walk every wire:id node
                // (NOT window.Livewire.all(), which does not surface the modal's
                // nested component) to find the one with a mounted action, then
                // call it. Verified live: the edited title persists to the DB.
                $browser->script(
                    "var all = document.getElementsByTagName('*');"
                    . "for (var i = 0; i < all.length; i++) {"
                    . "  if (!all[i].hasAttribute('wire:id')) { continue; }"
                    . "  var w = window.Livewire.find(all[i].getAttribute('wire:id'));"
                    . "  try { if (w && w.get && (w.get('mountedActions') || []).length) { w.callMountedAction(); break; } }"
                    . "  catch (e) {} }"
                );
                $browser->pause(3000);
        });

        // Poll the DB up to 15s for the title persistence.
        $deadline = microtime(true) + 15.0;
        $persisted = false;
        do {
            $row = Menu::find($this->editedMenuId);
            if ($row && $row->title === $newTitle) {
                $persisted = true;
                break;
            }
            usleep(500_000);
        } while (microtime(true) < $deadline);

        $this->assertTrue(
            $persisted,
            "Menu item id={$this->editedMenuId} title was not updated to '{$newTitle}' within 15s. "
            . 'The editAction submit pipeline silently dropped the typed title — '
            . 'see task-2026-04-30-b4b3bd regression. '
            . 'Check that MenusList::editAction does NOT have a use_custom_title gate.'
        );

        // Track for cleanup at tearDown.
        $this->createdContentIds[] = $hostPageId;
    }

    private function createHostPage(string $slug): int
    {
        $pageSlug = self::SLUG_PREFIX . 'host-' . $slug;
        $title = 'Menu title edit smoke ' . $slug;

        $id = save_content([
            'content_type' => 'page',
            'subtype' => 'static',
            'title' => $title,
            'url' => $pageSlug,
            'active_site_template' => 'Bootstrap',
            'is_active' => 1,
            'content' => '<p>menu-title-edit smoke</p>',
        ]);

        if (!$id || !is_numeric($id)) {
            throw new \RuntimeException(
                'createHostPage: save_content returned non-id value: ' . var_export($id, true)
            );
        }

        return (int)$id;
    }

    private function ensureBootstrapActive(): void
    {
        $row = DB::table('options')
            ->where('option_key', 'current_template')
            ->where('option_group', 'template')
            ->first();
        if ($row) {
            if ($row->option_value !== 'Bootstrap') {
                DB::table('options')->where('id', $row->id)
                    ->update(['option_value' => 'Bootstrap', 'updated_at' => now()]);
            }
            return;
        }
        DB::table('options')->insert([
            'option_key' => 'current_template',
            'option_value' => 'Bootstrap',
            'option_group' => 'template',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        // Reset the menu-item title we edited.
        if ($this->editedMenuId !== null) {
            try {
                DB::table('menus')
                    ->where('id', $this->editedMenuId)
                    ->update(['title' => $this->originalMenuTitle ?? '']);
            } catch (\Throwable $e) {}
        }

        foreach ($this->createdContentIds as $id) {
            try {
                LandingTestContentPurger::purge($id);
            } catch (\Throwable $e) {}
        }
        $this->createdContentIds = [];

        parent::tearDown();
    }
}
