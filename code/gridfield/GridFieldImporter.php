<?php

namespace BurnBright\ImportExport\GridField;

use SilverStripe\Model\ArrayData;
use SilverStripe\ORM\HasManyList;
use SilverStripe\View\Requirements;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\AssetAdmin\Forms\UploadField;
use SilverStripe\Forms\GridField\GridField_FormAction;
use SilverStripe\Forms\GridField\GridField_URLHandler;
use BurnBright\ImportExport\BulkLoader\BetterBulkLoader;
use SilverStripe\Forms\GridField\GridField_HTMLProvider;
use BurnBright\ImportExport\GridField\GridFieldImporter_Request;
use BurnBright\ImportExport\BulkLoader\Sources\CsvBulkLoaderSource;

/**
 * Adds a way to import data to the GridField's DataList
 */
class GridFieldImporter implements GridField_HTMLProvider, GridField_URLHandler
{

    /**
     * The BulkLoader to load with
     * @var string
     */
    protected $loader = null;

    /**
     * Can the user clear records
     * @var boolean
     */
    protected $canClearData = true;

    /**
     * @param string $targetFragment
     */
    public function __construct(
        /**
         * Fragment to write the button to
         */
        protected $targetFragment = "after"
    )
    {
    }

    /**
     * Set the bulk loader for this importer
     * @param BetterBulkLoader $loader
     * @return GridFieldImporter
     */
    public function setLoader(BetterBulkLoader $loader)
    {
        $this->loader = $loader;

        return $this;
    }

    /**
     * Get the BulkLoader
     * @return BetterBulkLoader
     */
    public function getLoader(GridField $gridField)
    {
        if (!$this->loader) {
            $this->loader = $this->scaffoldLoader($gridField);
        }

        return $this->loader;
    }

    /**
     * Scaffold a bulk loader, if none is provided
     */
    public function scaffoldLoader(GridField $gridField)
    {
        $gridlist = $gridField->getList();
        $class = ($gridlist instanceof HasManyList) ?
                "ListBulkLoader" : "BetterBulkLoader";
        //set the correct constructor argument
        $arg = ($class === "ListBulkLoader" ||
            is_subclass_of($class, "ListBulkLoader")) ?
                $gridlist : $gridField->getModelClass();
        $loader = new $class($arg);
        $loader->setSource(new CsvBulkLoaderSource());

        return $loader;
    }

    /**
     * @param boolean $canClearData
     */
    public function setCanClearData($canClearData = true)
    {
        $this->canClearData = $canClearData;
    }

    /**
     * Get can clear data flag
     */
    public function getCanClearData()
    {
        return $this->canClearData;
    }

    /**
     * Get the html/css button and upload field to perform import.
     */
    public function getHTMLFragments($gridField)
    {
        $button = GridField_FormAction::create($gridField, 'import', _t('TableListField.CSVIMPORT', 'Import from CSV'), 'import', null);
        $button->setAttribute('data-icon', 'drive-upload');
        $button->addExtraClass('no-ajax');

        $uploadfield = $this->getUploadField($gridField);
        $data = [
            'Button' => $button,
            'UploadField' => $uploadfield
        ];
        $importerHTML = ArrayData::create($data)
                    ->renderWith("GridFieldImporter");
        Requirements::javascript('burnbright/silverstripe-importexport: javascript/GridFieldImporter.js');

        return [
            $this->targetFragment => $importerHTML
        ];
    }

    /**
     * Return a configured UploadField instance
     *
     * @param  GridField $gridField Current GridField
     * @return UploadField          Configured UploadField instance
     */
    public function getUploadField(GridField $gridField)
    {
        $uploadField = UploadField::create(
                $gridField->Name."_ImportUploadField", 'Upload CSV'
            )
            ->setForm($gridField->getForm())
            ->setAttribute('url', $gridField->Link('importer/upload'))
            ->setAttribute('edit_url', $gridField->Link('importer/import'))
            ->setAttribute('allowedMaxFileNumber', 1)
            ->setAttribute('changeDetection', false)
            ->setAttribute('canPreviewFolder', false)
            ->setAttribute('canAttachExisting', false)
            ->setAttribute('overwriteWarning', false)
            ->setAllowedExtensions(['csv'])
            ->setFolderName('csvImports') //TODO: don't store temp CSV in assets
            ->addExtraClass("import-upload-csv-field");

        return $uploadField;
    }

    public function getActions($gridField)
    {
        return ['importer'];
    }

    public function getURLHandlers($gridField)
    {
        return [
            'importer' => 'handleImporter'
        ];
    }

    /**
     * Pass importer requests to a new GridFieldImporter_Request
     */
    public function handleImporter($gridField, $request = null)
    {
        $singleton = singleton($gridField->getModelClass());
        if (!$singleton->canCreate() || !$singleton->canEdit()) {
            throw new \SilverStripe\Control\HTTPResponse_Exception('Forbidden', 403);
        }
        $controller = $gridField->getForm()->getController();
        $handler    = GridFieldImporter_Request::create($gridField, $this, $controller);

        return $handler->handleRequest($request);
    }
}
