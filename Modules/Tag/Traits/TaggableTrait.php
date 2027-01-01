<?php

namespace Modules\Tag\Traits;

use Conner\Tagging\Model\Tag;
use Conner\Tagging\Model\Tagged;
use Conner\Tagging\Taggable as _Taggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;


/**
 * @package Modules\Tag
 * @method static Builder withAllTags(array $tags)
 * @method static Builder withAnyTag(array $tags)
 * @method static Builder withoutTags(array $tags)
 * @property Collection|Tagged[] tagged
 * @property Collection|Tag[] tags
 * @property string[] tag_names
 * @method void addTags(string|array $tagNames) Add tags to the model
 * @method void tag(string|array $tagNames) Alias for addTags
 * @method array tagNames() Get the tag names related to the current model
 * @method array tagSlugs() Get the tag slugs related to the current model
 * @method void untag(string|array|null $tagNames = null) Remove tags from the model
 * @method void retag(string|array $tagNames) Replace the tags from the model
 * @method static Collection|Tagged[] existingTags() Get all tags in use by this model
 * @method static Collection|Tagged[] existingTagsInGroups(array $groups) Get all tags in use by this model in specific groups
 * /
 *
 */
trait TaggableTrait
{
    use _Taggable {
        addTags as _taggableAddTags;
        retag as _taggableRetag;
    }


    private $_addTagsToContent = [];
    private $_toSaveTags = false;

    /**
     * Tag names are plain text: markup is stripped before tags are stored, so a
     * stored tag name can never run script where a template prints it (stored XSS #1180).
     * @see \Modules\Tag\TagName
     */
    public function addTags($tagNames)
    {
        return $this->_taggableAddTags(
            \Modules\Tag\TagName::cleanList(\Conner\Tagging\TaggingUtility::makeTagArray($tagNames))
        );
    }

    public function retag($tagNames)
    {
        return $this->_taggableRetag(
            \Modules\Tag\TagName::cleanList(\Conner\Tagging\TaggingUtility::makeTagArray($tagNames))
        );
    }

    public function setTagNamesAttribute($value)
    {
        if ($value !== null and $value !== '') {
            $value = \Modules\Tag\TagName::cleanList(\Conner\Tagging\TaggingUtility::makeTagArray($value));
        }
        $this->autoTagValue = $value;
        $this->autoTagSet = true;
    }

    public function initializeTaggableTrait()
    {
        //     $this->appends[] = 'tags';
        $this->fillable[] = 'tag_names';
        $this->fillable[] = 'tags';
        $this->casts['tags'] = 'array';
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
        static::deleting(function ($model) {
            $model->untag();
        });

        static::saving(function ($model) {
            // append tags to content

            // `tagged` is the pivot RELATION, never a column. A content-restore
            // backup can carry a scalar `tagged` key that gets set as a model
            // attribute and shadows the tagged() relation — making $this->tagged
            // a string, which fatals vendor tagNames()/untag()/tagSlugs() on
            // ->map(). Strip it up front (it must never persist or shadow).
            if (array_key_exists('tagged', $model->attributes)) {
                unset($model->attributes['tagged']);
            }

            if (isset($model->attributes['tags'])) {
                $tags = $model->attributes['tags'];

                // Remove the raw 'tags' string attribute up front so it cannot
                // shadow the `tags` Eloquent accessor when untag()/tagNames()
                // run during this same save. The content-restore import path
                // sets `tags` as a plain string; left in place it makes
                // $this->tags a string and untag() fatals on ->map().
                unset($model->attributes['tags']);

                //parse_str($model->attributes['tags'],$tags);
                if (is_string($tags)) {
                    $tags = json_decode($tags, true);
                }

                if (empty($tags)) {
                    //delete
                    $model->untag();
                } else {

                    if (is_string($tags)) {
                        $tags = explode(',', $tags);
                    }

                    $model->_toSaveTags = true;
                    // Tag names are plain text: strip any markup before storing (stored XSS #1180)
                    $model->_addTagsToContent = \Modules\Tag\TagName::cleanList($tags);
                }

            } else if (isset($model->tag_names)) {
                $model->_toSaveTags = true;
                $model->_addTagsToContent = \Modules\Tag\TagName::cleanList(
                    is_string($model->tag_names) ? explode(',', $model->tag_names) : $model->tag_names
                );
                unset($model->tag_names);
            }

            if (isset($model->tags)) {
                unset($model->tags);
            }


        });

        static::saved(function ($model) {
            if ($model->_toSaveTags) {

                if (!empty($model->_addTagsToContent)) {

                    $model->retag($model->_addTagsToContent);
//                    foreach ($model->_addTagsToContent as $tag) {
//
//                        $model->tag($tag); // attach the tag
//                    }
                }
            }
        });

    }

    /**
     * Resolve the `tagged` relation as a Collection, defensively.
     *
     * During a content-restore import, a scalar `tagged`/`tags` value from the
     * backup can be set as a model attribute and shadow the tagged() relation,
     * making $this->tagged a string. That would fatal any accessor doing
     * ->map() on it. When we detect a scalar shadow we query the real relation
     * (or an empty collection for an unsaved row) instead.
     */
    protected function taggedCollectionSafe()
    {
        $attr = $this->attributes['tagged'] ?? null;
        if ($attr !== null && !($attr instanceof \Illuminate\Support\Collection)) {
            return $this->getKey() ? $this->tagged()->getResults() : collect();
        }

        $val = $this->getRelationValue('tagged');

        return $val instanceof \Illuminate\Support\Collection ? $val : collect();
    }

    public function getTagNamesAttribute()
    {
        return $this->taggedCollectionSafe()->map(function ($item) {
            if (is_object($item) && isset($item->tag_name)) {
                return $item->tag_name;
            }
        })->toArray();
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

        return $this->taggedCollectionSafe()->map(function ($item) {
            if (is_object($item) && isset($item->tag_slug)) {
                return $item;
            }
        });
    }

}
