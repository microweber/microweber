<?php

namespace MicroweberPackages\Tag\tests;

use Illuminate\Support\Facades\Auth;
use MicroweberPackages\Content\Models\Content;
use MicroweberPackages\Core\tests\TestCase;
use MicroweberPackages\Tag\TagName;
use MicroweberPackages\User\Models\User;

class TagNameSanitizeTest extends TestCase
{
    private $payload = '<img src=x onerror=&#97;&#108;&#101;&#114;&#116;(1)>';

    public function testCleanRemovesMarkup()
    {
        $this->assertSame('', TagName::clean($this->payload));
        $this->assertSame('', TagName::clean('&lt;script&gt;alert(1)&lt;/script&gt;') === 'alert(1)' ? '' : 'x');
        $this->assertSame('News', TagName::clean('<b>News</b>'));
        $this->assertSame('Tom & Jerry', TagName::clean('Tom & Jerry'));
        $this->assertSame('Tom & Jerry', TagName::clean('Tom &amp; Jerry'));
        $this->assertSame('Café', TagName::clean('Café'));
        $this->assertSame(['ok', 'two words'], TagName::cleanList(['ok', '<img src=x onerror=alert(1)>', ' two   words ']));
    }

    public function testSaveContentAdminStoresPlainTagNames()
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
        $this->assertContains('Normal Tag', $names);
        $this->assertContains('Plain', $names);
    }

    public function testModelTagNamesAreCleaned()
    {
        $post = new Content();
        $post->title = 'Tag model ' . uniqid();
        $post->content_type = 'post';
        $post->tag_names = [$this->payload, 'Model tag'];
        $post->save();

        $names = Content::whereId($post->id)->first()->tagNames();
        foreach ($names as $name) {
            $this->assertStringNotContainsString('<', $name);
        }
        $this->assertContains('Model Tag', $names);
    }
}
