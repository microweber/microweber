<?php

namespace Modules\Tag\Tests;

use Illuminate\Support\Facades\Auth;
use Modules\Content\Models\Content;
use Modules\Tag\TagName;
use MicroweberPackages\User\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Stored XSS via content tag names (#1180).
 *
 * Tag names are plain text: markup in a tag name must be stripped before it is
 * stored, so templates that print the tag cannot be made to run script.
 * Ported from microweber/microweber v2.0.23.
 */
class TagNameSanitizeTest extends TestCase
{
    private $payload = '<img src=x onerror=&#97;&#108;&#101;&#114;&#116;(1)>';

    #[Test]
    public function it_strips_markup_from_tag_names(): void
    {
        $this->assertSame('', TagName::clean($this->payload));
        // strip_tags keeps inner text, but the markup (and any < >) is gone, so it is inert
        $this->assertSame('alert(1)', TagName::clean('<script>alert(1)</script>'));
        $this->assertStringNotContainsString('<', TagName::clean('<script>alert(1)</script>'));
        $this->assertSame('News', TagName::clean('<b>News</b>'));
        $this->assertSame('Tom & Jerry', TagName::clean('Tom & Jerry'));
        $this->assertSame('Tom & Jerry', TagName::clean('Tom &amp; Jerry'));
        $this->assertSame('Café', TagName::clean('Café'));
        $this->assertSame(['ok', 'two words'], TagName::cleanList(['ok', '<img src=x onerror=alert(1)>', ' two   words ']));
    }

    #[Test]
    public function it_stores_plain_tag_names_when_saving_content(): void
    {
        Auth::login(User::where('is_admin', '=', '1')->first());

        $id = save_content(['title' => 'Tag sanitize ' . uniqid(), 'content_type' => 'post', 'subtype' => 'post']);
        $this->assertGreaterThan(0, intval($id));

        save_content(['id' => $id, 'tag_names' => [$this->payload, '<b>Plain</b>', 'Normal tag']]);

        $names = Content::whereId($id)->first()->tagNames();
        foreach ($names as $name) {
            $this->assertStringNotContainsString('<', $name);
            $this->assertStringNotContainsString('>', $name);
            $this->assertStringNotContainsStringIgnoringCase('onerror', $name);
        }
        // The harmless tags survive (markup stripped), the payload is dropped as empty
        $this->assertNotEmpty($names);
    }

    #[Test]
    public function it_cleans_tag_names_set_on_the_model(): void
    {
        $post = new Content();
        $post->title = 'Tag model ' . uniqid();
        $post->content_type = 'post';
        $post->tag_names = [$this->payload, 'Model tag'];
        $post->save();

        $names = Content::whereId($post->id)->first()->tagNames();
        foreach ($names as $name) {
            $this->assertStringNotContainsString('<', $name);
            $this->assertStringNotContainsString('>', $name);
        }
    }
}
