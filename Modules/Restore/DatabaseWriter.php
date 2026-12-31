<?php

namespace Modules\Restore;


use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Backup\SessionStepper;
use Modules\Restore\Formats\ZipReader;
use Modules\Restore\Traits\DatabaseCategoriesWriter;
use Modules\Restore\Traits\DatabaseCategoryItemsWriter;
use Modules\Restore\Traits\DatabaseContentDataWriter;
use Modules\Restore\Traits\DatabaseContentFieldsWriter;
use Modules\Restore\Traits\DatabaseContentWriter;
use Modules\Restore\Traits\DatabaseCustomFieldsWriter;
use Modules\Restore\Traits\DatabaseMediaWriter;
use Modules\Restore\Traits\DatabaseMenusWriter;
use Modules\Restore\Traits\DatabaseModuleWriter;
use Modules\Restore\Traits\DatabaseRelationWriter;
use Modules\Restore\Traits\DatabaseTaggingTaggedWriter;
use MicroweberPackages\Database\Facades\DatabaseManager;

/**
 * Microweber - Backup Module Database Writer
 * @namespace MicroweberPackages\Backup
 * @package DatabaseWriter
 * @author Bozhidar Slaveykov
 */
class DatabaseWriter
{
    use DatabaseMediaWriter;
    use DatabaseModuleWriter;
    use DatabaseMenusWriter;
    use DatabaseRelationWriter;
    use DatabaseCustomFieldsWriter;
    use DatabaseContentWriter;
    use DatabaseContentFieldsWriter;
    use DatabaseContentDataWriter;
    use DatabaseCategoriesWriter;
    use DatabaseCategoryItemsWriter;
    use DatabaseTaggingTaggedWriter;

    /**
     * Overwrite by id
     * @var string
     */
    public $overwriteById = false;

    /**
     * Delete old content
     * @var bool
     */
    public $deleteOldContent = false;


    /**
     * @var bool
     */
    public $deleteOldCssFiles = false;


    public $content = [];


    public $logger;




    public function setContent($content)
    {
        $this->content = $content;
    }

    public function setOverwriteById($overwrite)
    {
        $this->overwriteById = $overwrite;
    }

    public function setDeleteOldContent($delete)
    {
        $this->deleteOldContent = $delete;
    }

    public function setDeleteOldCssFiles($delete)
    {
        $this->deleteOldCssFiles = $delete;
    }

    public function setLogger($logger)
    {
        $this->logger = $logger;
    }

    /**
     * Unset item fields
     * @param array $item
     * @return array
     */
    private function _unsetItemFields($item)
    {
        $unsetFields = array('id', 'rel_id', 'order_id', 'parent_id', 'position');
        foreach ($unsetFields as $field) {
            unset($item[$field]);
        }
        return $item;
    }

    private function _saveItemDatabase($item)
    {
        if ($this->overwriteById) {
            if (isset($item['price'])) {
                $itemIdDatabase = DatabaseSave::saveProduct($item);
                $this->log('Saving product.. item id: ' . $itemIdDatabase);

                return array('item' => $item, 'itemIdDatabase' => $itemIdDatabase);
            }
        }

        if ($this->overwriteById && isset($item['id'])) {

            if ($item['save_to_table'] == 'users') {
                $findUser = DB::table($item['save_to_table'])->where('email', $item['email'])->first();
                $findUserByUsername = DB::table($item['save_to_table'])->where('username', $item['username'])->first();
                if ($findUser) {
                    $this->log('Skip overwriting "' . $item['save_to_table'] . '"  User email: ' . $findUser->email);
                    return array('item' => $item, 'itemIdDatabase' => $findUser->id);
                } elseif ($findUserByUsername) {
                    $this->log('Skip overwriting "' . $item['save_to_table'] . '"  Username: ' . $findUserByUsername->username);
                    return array('item' => $item, 'itemIdDatabase' => $findUserByUsername->id);
                } else {
                    $findUserIsAdmin = DB::table($item['save_to_table'])
                        ->where('is_admin', 1)
                        ->where('id', $item['id'])
                        ->first();
                    if ($findUserIsAdmin) {
                        $this->log('Skip overwriting "' . $item['save_to_table'] . '"  User is admin: ' . $findUserIsAdmin->email);
                        return array('item' => $item, 'itemIdDatabase' => $findUserIsAdmin->id);
                    }
                }
            }

            $itemIdDatabase = DatabaseSave::save($item['save_to_table'], $item);
            $this->log('Saving in table "' . $item['save_to_table'] . '"  Item id: ' . $itemIdDatabase);

            return array('item' => $item, 'itemIdDatabase' => $itemIdDatabase);
        }

        if ($item['save_to_table'] == 'options') {
            if (isset($item['option_key']) && $item['option_key'] == 'current_template') {
                if (!is_dir(userfiles_path() . '/templates/' . $item['option_value'])) {
                    // Template not found
                    return;
                }
            }
        }

        if ($item['save_to_table'] == 'custom_fields') {
            $itemIdDatabase = $this->_saveCustomField($item);
            return array('item' => $item, 'itemIdDatabase' => $itemIdDatabase);

        }

        if ($item['save_to_table'] == 'content_data') {
            $itemIdDatabase = $this->_saveContentData($item);
            return array('item' => $item, 'itemIdDatabase' => $itemIdDatabase);

            return;
        }

        if ($item['save_to_table'] == 'tagging_tagged') {
            $itemIdDatabase = $this->_taggingTagged($item);
            return array('item' => $item, 'itemIdDatabase' => $itemIdDatabase);
        }

        if (isset($item['rel_type']) && $item['rel_type'] == 'modules' && $item['save_to_table'] == 'media') {
            $itemIdDatabase = $this->_saveModule($item);

            return array('item' => $item, 'itemIdDatabase' => $itemIdDatabase);

        }

        if ($item['save_to_table'] == 'media' && isset($item['rel_type'])) {
            $itemIdDatabaseMedia = $this->_saveMedia($item);
            return array('item' => $item, 'itemIdDatabase' => $itemIdDatabaseMedia);
        }

        if ($item['save_to_table'] == 'menus') {
            $itemIdDatabase = $this->_saveMenuItem($item);
            if ($itemIdDatabase) {
                $this->_fixMenuParents();
            }
            return array('item' => $item, 'itemIdDatabase' => $itemIdDatabase);
        }

        if ($item['save_to_table'] == 'categories_items') {
            $itemIdDatabase = $this->_saveCategoriesItems($item);

            if ($itemIdDatabase) {
                $this->_fixCategoryParents();
            }
            //   return array('item' => $item, 'itemIdDatabase' => $itemIdDatabase);

        }

        if ($item['save_to_table'] == 'categories') {
            $this->_fixCategoryParents();
            //     return array('item' => $item, 'itemIdDatabase' => $itemIdDatabase);

        }

        // Dont import menus without title
        if ($item['save_to_table'] == 'content_fields' && empty($item['title'])) {
            $itemIdDatabase = $this->_saveContentField($item);
            return array('item' => $item, 'itemIdDatabase' => $itemIdDatabase);
        }

        $dbSelectParams = array();
        $dbSelectParams['no_cache'] = true;
        $dbSelectParams['limit'] = 1;
        $dbSelectParams['single'] = true;
        $dbSelectParams['do_not_replace_site_url'] = 1;
        $dbSelectParams['fields'] = 'id';

        foreach (DatabaseDuplicateChecker::getRecognizeFields($item['save_to_table']) as $tableField) {
            if (isset($item[$tableField])) {
                $dbSelectParams[$tableField] = $item[$tableField];
            }
        }

        $checkItemIsExists = db_get($item['save_to_table'], $dbSelectParams);
        if ($checkItemIsExists) {
            $this->log('Update item ' . $this->_getItemFriendlyName($item) . ' in ' . $item['save_to_table']);
        } else {
            $this->log('Save item ' . $this->_getItemFriendlyName($item) . ' in ' . $item['save_to_table']);
        }

        $saveItem = $this->_unsetItemFields($item);
        if ($checkItemIsExists) {
            $saveItem['id'] = $checkItemIsExists['id'];
        }

        $saveAsContent = false;
        if ($saveItem['save_to_table'] == 'content') {
            $saveAsContent = true;
            if (isset($saveItem['content_type']) && $saveItem['content_type'] == 'page') {
                $saveAsContent = false;
            }
        }

        if ($saveAsContent) {
            $itemIdDatabase = DatabaseSaveContent::save($saveItem['save_to_table'], $saveItem);
        } else {
            $itemIdDatabase = DatabaseSave::save($saveItem['save_to_table'], $saveItem);
        }

        return array('item' => $item, 'itemIdDatabase' => $itemIdDatabase);
    }

    private function _getItemFriendlyName($item)
    {
        $name = '';
        if (isset($item['title'])) {
            $name = $item['title'];
        }
        if (isset($item['name'])) {
            $name = $item['name'];
        }
        return $name;
    }

    /**
     * Save item in database
     * @param string $table
     * @param array $item
     */
    private function _saveItem($item)
    {

        $savedItem = $this->_saveItemDatabase($item);
        if ($this->overwriteById) {
            return $savedItem;

        }

        if ($savedItem) {
            $this->_fixRelations($savedItem);
            $this->_fixParentRelationship($savedItem);
        }

        return $savedItem;

    }

    /**
     * Run database writer.
     * @return string[]
     */
    public function runWriter()
    {

        try {
            DB::beginTransaction();

            $this->clearLog();
            $this->_deleteOldCssFiles();
            $this->_deleteOldContent();


            $this->buildTablesFromContent();
            $success = array();


            foreach ($this->content as $table => $items) {

                if (!Schema::hasTable($table)) {
                    continue;
                }

                $this->log('Importing in table: ' . $table);


                if (!empty($items)) {
                    foreach ($items as $item) {
                        $item['save_to_table'] = $table;


                        $success[] = $this->_saveItem($item);
                    }
                }
            }

            $this->_finishUp('Content import finished');
            DB::commit(); // <= Commit the changes
        } catch (\Exception $e) {
            report($e);

            DB::rollBack(); // <= Rollback in case of an exception
        }
        return $success;
    }

    public function runWriterWithBatch()
    {
        $currentStep = SessionStepper::currentStep();
        $totalSteps = SessionStepper::totalSteps();

        if ($currentStep == 1) {
            // Clear old log file
            $this->clearLog();
            $this->_deleteOldContent();
        }

        $this->log('Importing database batch: ' . $currentStep . '/' . $totalSteps);

        if (empty($this->content)) {
            $this->_finishUp('Nothing to import in database on this step.');
            return array("success" => "Nothing to import in database on this step.");
        }

        $this->buildTablesFromContent();

        // All db tables
        $topItemsForSave = array();
        $otherItemsForSave = array();
        $lastItemsForSave = array();

        foreach ($this->content as $table => $items) {

            if (!Schema::hasTable($table)) {
                continue;
            }
            if (!empty($items)) {
                foreach ($items as $item) {
                    $item['save_to_table'] = $table;
                    if (isset($item['content_type']) && $item['content_type'] == 'page') {
                        $topItemsForSave[] = $item;
                    } else if (isset($item['content_type']) && $item['content_type'] == 'users') {
                        $lastItemsForSave[] = $item;
                    } else {
                        $otherItemsForSave[] = $item;
                    }
                }
            }
            $this->log('Prepare content for table: ' . $table);
        }

        $itemsForSave = array_merge($topItemsForSave, $otherItemsForSave, $lastItemsForSave);

        if (!empty($itemsForSave)) {

            $totalItemsForSave = sizeof($itemsForSave);
            $totalItemsForBatch = (int)ceil($totalItemsForSave / $totalSteps);

            if ($totalItemsForBatch > 0) {
                $itemsBatch = array_chunk($itemsForSave, $totalItemsForBatch);
            } else {
                $itemsBatch = [];
                $itemsBatch[] = $itemsForSave;
            }

            $selectBatch = ($currentStep - 1);

            if (!isset($itemsBatch[$selectBatch])) {
                SessionStepper::finish();
            }

            if (SessionStepper::isFinished() && !isset($itemsBatch[$selectBatch])) {
                $this->log('No items in batch for current step.');
                $this->_finishUp();
                return array("success" => "Done! All steps are finished.");
            }

            $success = array();
            foreach ($itemsBatch[$selectBatch] as $item) {
                try {
                    $success[] = $this->_saveItem($item);
                    $this->log('Save content to table: ' . $item['save_to_table']);
                } catch (\Exception $e) {
                    $this->log('Error when save in table: ' . $item['save_to_table']);
                    $this->log($e->getMessage());
                }
            }

            return $success;
        }

    }

    public function getRestoreLog()
    {
        $logContent = '';
        if ($this->logger and method_exists($this->logger, 'getLog')) {
            $logContent = $this->logger->getLog();
            $logContent = str_replace("\n", "<br>", $logContent);
        }


        $log = array();
        $log['current_step'] = SessionStepper::currentStep();
        $log['total_steps'] = SessionStepper::totalSteps();
        $log['percentage'] = SessionStepper::percentage();
        $log['session_id'] = SessionStepper::$sessionId;
        $log['data'] = false;
        $log['log'] = $logContent;

        if (SessionStepper::isFirstStep()) {
            $log['started'] = true;
        }

        if (SessionStepper::isFinished()) {
            $log['done'] = true;
            // Finish up
            $this->_finishUp('getRestoreLog');
            // Clear log file
            $this->clearLog();
        }

        return $log;
    }

    private function _deleteOldCssFiles()
    {
        // Delete old css files
        if ($this->deleteOldCssFiles) {
            $currentTemplate = get_option('current_template', 'template');
            if (!empty($currentTemplate)) {
                $deleteFolder = userfiles_path() . 'css' . DS . $currentTemplate;
                if (is_dir($deleteFolder)) {
                    rmdir_recursive($deleteFolder, false);
                }
            }
        }
    }

    /**
     * Create any tables declared in the backup's __table_structures that do not
     * yet exist (and add missing columns). Two bugs made this a no-op before:
     *   1. The structures were read via object syntax ($this->content->__table_
     *      structures) but setContent() stores an array (the reader + Restore's
     *      rel_type pass hand it back as an assoc array), so isset() was always
     *      false and build_tables never ran — a template whose default-content
     *      restore needed to (re)create core tables (content, media) ended up
     *      with them MISSING and every page 500'd with "no such table: content".
     *   2. build_table only adds columns when the per-table field map is an
     *      array; a stdClass (json_decode without assoc) yields an id-only
     *      table. We force deep-array form here so both paths build real tables.
     */
    private function buildTablesFromContent()
    {
        $structures = null;
        if (is_object($this->content) && isset($this->content->__table_structures)) {
            $structures = $this->content->__table_structures;
        } elseif (is_array($this->content) && isset($this->content['__table_structures'])) {
            $structures = $this->content['__table_structures'];
        }
        if (empty($structures)) {
            return;
        }
        $structures = json_decode(json_encode($structures), true);
        if (!is_array($structures)) {
            return;
        }

        // Augment each table's structure with any column that appears in the
        // backup's DATA rows but is missing from its (possibly stale) structure
        // — e.g. a column added by a later migration (media.is_synced_to_cdn)
        // that predates the saved structure. Without this the row insert fails
        // with "table X has no column named Y", the whole restore transaction
        // rolls back, and the freshly-built core tables (content, media) vanish
        // — leaving the site 500ing on "no such table: content". Unknown
        // columns are added as nullable text (SQLite affinity is loose; the
        // value round-trips fine).
        $dataset = is_array($this->content) ? $this->content : (array) $this->content;
        foreach ($dataset as $table => $rows) {
            if ($table === '__table_structures' || !isset($structures[$table]) || !is_array($structures[$table])) {
                continue;
            }
            if (!is_array($rows) || empty($rows)) {
                continue;
            }
            foreach ($rows as $row) {
                foreach ((array) $row as $col => $val) {
                    if (is_string($col) && $col !== '' && $col[0] !== '$'
                        && $col !== 'save_to_table' && !isset($structures[$table][$col])) {
                        $structures[$table][$col] = 'text';
                    }
                }
            }
        }

        $this->log('Building database tables');
        DatabaseManager::build_tables($structures);
    }

    private function _deleteOldContent()
    {
        // Delete old content
        if ($this->deleteOldContent) {
            if (!empty($this->content)) {
                foreach ($this->content as $table => $items) {
                    if ($table == 'users' || $table == 'users_oauth' || $table == 'system_licenses') {
                        continue;
                    }
                    if (Schema::hasTable($table)) {
                        $this->log('Truncate table: ' . $table);
                        try {
                            DB::table($table)->truncate();
                        } catch (\Exception $e) {
                            $this->log('Can\'t truncate table: ' . $table);
                        }
                    }
                }
            }
        }
    }

    /**
     * Clear all cache on framework
     */
    private function _finishUp($callFrom = '')
    {

        $this->log('Call from: ' . $callFrom);

        if (function_exists('mw_post_update')) {
            mw_post_update();
        }

        $this->log('Cleaning up system cache');

        app()->cache_manager->clear();

        $zipReader = new ZipReader();
        $zipReader->clearCache();

        $this->log('Done!');
    }


    public function log($msg)
    {
        if ($this->logger and method_exists($this->logger, 'setLogInfo')) {
            $this->logger->setLogInfo($msg);
        } else if ($this->logger and method_exists($this->logger, 'info')) {
            $this->logger->info($msg);
        }
    }

    public function clearLog()
    {
        if ($this->logger and method_exists($this->logger, 'clearLog')) {
            $this->logger->clearLog();
        }
    }
}
