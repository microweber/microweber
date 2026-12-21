<?php

namespace MicroweberPackages\Tag\Traits;

use Conner\Tagging\Taggable as _Taggable;


use Conner\Tagging\Events\TagAdded;
use Conner\Tagging\Events\TagRemoved;
use Conner\Tagging\Model\Tag;
use Conner\Tagging\Model\Tagged;
use Conner\Tagging\TaggingUtility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * @package Conner\Tagging
 * @method static Builder withAllTags(array $tags)
 * @method static Builder withAnyTag(array $tags)
 * @method static Builder withoutTags(array $tags)
 * @property Collection|Tagged[] tagged
 * @property Collection|Tag[] tags
 * @property string[] tag_names
 */
trait TaggableTrait
{
    use _Taggable;


    private $_addTagsToContent = [];
    private $_toSaveTags = false;

    /**
     * Tag names are plain text: markup is removed before tags are stored.
     * @see \MicroweberPackages\Tag\TagName
     */
    public function addTags($tagNames, $locale = 'en')
    {
        $tagNames = \MicroweberPackages\Tag\TagName::cleanList(TaggingUtility::makeTagArray($tagNames));
        foreach ($tagNames as $tagName) {
            $this->addSingleTag($tagName, $locale);
        }
    }

    public function retag($tagNames)
    {
        $tagNames = \MicroweberPackages\Tag\TagName::cleanList(TaggingUtility::makeTagArray($tagNames));
        $currentTagNames = $this->tagNames();

        $deletions = array_diff($currentTagNames, $tagNames);
        $additions = array_diff($tagNames, $currentTagNames);

        $this->untag($deletions);

        foreach ($additions as $tagName) {
            $this->addSingleTag($tagName);
        }
    }

    public function setTagNamesAttribute($value)
    {
        if ($value) {
            $value = \MicroweberPackages\Tag\TagName::cleanList(TaggingUtility::makeTagArray($value));
        }
        $this->autoTagValue = $value;
        $this->autoTagSet = true;
    }

    public function initializeTaggableTrait()
    {
      //  $this->appends[] = 'tags';
        $this->fillable[] = 'tag_names';
    }

    /**
     * Delete tags that are not used anymore
     */
    public static function shouldDeleteUnused(): bool
    {
        return true;
    }

    /**
     * Should untag on delete
     */
    public static function untagOnDelete()
    {
        return true;
    }

    public static function bootTaggableTrait()
    {
        static::deleting(function($model) {
            $model->untag();
        });

        static::saving(function ($model) {
            // append tags to content
            if (isset($model->tag_names)) {
                $model->_toSaveTags = true;
                $model->_addTagsToContent = \MicroweberPackages\Tag\TagName::cleanList(is_string($model->tag_names) ? explode(',', $model->tag_names) : $model->tag_names);
                unset($model->tag_names);
            }
        });

        static::saved(function ($model) {
            if ($model->_toSaveTags) {
                if (!empty($model->_addTagsToContent)) {
                    foreach ($model->_addTagsToContent as $tag) {
                        $model->tag($tag); // attach the tag
                    }
                }
            }
        });

    }

    /**
     * Return collection of tags related to the tagged model
     * TODO : I'm sure there is a faster way to build this, but
     * If anyone knows how to do that, me love you long time.
     *
     * @return \Illuminate\Database\Eloquent\Collection|Tagged[]
     */
    public function getTagsAttribute()
    {
        return $this->tagged->map(function(Tagged $item){
            if (isset($item->tag_slug)) {
                return $item;
            }
        });
    }
}
