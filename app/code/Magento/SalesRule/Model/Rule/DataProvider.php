<?php
/**
 * Copyright 2016 Adobe
 * All Rights Reserved.
 */
namespace Magento\SalesRule\Model\Rule;

use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\SalesRule\Model\ResourceModel\Rule\Collection;
use Magento\SalesRule\Model\ResourceModel\Rule\CollectionFactory;
use Magento\SalesRule\Model\Rule;

/**
 * Data Provider for sales rule form
 */
class DataProvider extends \Magento\Ui\DataProvider\AbstractDataProvider
{
    /**
     * @var Collection
     */
    protected $collection;

    /**
     * @var array
     */
    protected $loadedData;

    /**
     * @var \Magento\Framework\Registry
     */
    protected $coreRegistry;

    /**
     * @var \Magento\SalesRule\Model\Rule\Metadata\ValueProvider
     */
    protected $metadataValueProvider;

    /**
     * @var DataPersistorInterface
     */
    private $dataPersistor;

    /**
     * Initialize dependencies.
     *
     * @param string $name
     * @param string $primaryFieldName
     * @param string $requestFieldName
     * @param CollectionFactory $collectionFactory
     * @param \Magento\Framework\Registry $registry
     * @param Metadata\ValueProvider $metadataValueProvider
     * @param array $meta
     * @param array $data
     * @param DataPersistorInterface $dataPersistor
     */
    public function __construct(
        $name,
        $primaryFieldName,
        $requestFieldName,
        CollectionFactory $collectionFactory,
        \Magento\Framework\Registry $registry,
        \Magento\SalesRule\Model\Rule\Metadata\ValueProvider $metadataValueProvider,
        array $meta = [],
        array $data = [],
        ?DataPersistorInterface $dataPersistor = null
    ) {
        $this->collection = $collectionFactory->create();
        $this->coreRegistry = $registry;
        $this->metadataValueProvider = $metadataValueProvider;
        $meta = array_replace_recursive($this->getMetadataValues(), $meta);
        $this->dataPersistor = $dataPersistor ?? \Magento\Framework\App\ObjectManager::getInstance()->get(
            DataPersistorInterface::class
        );
        parent::__construct($name, $primaryFieldName, $requestFieldName, $meta, $data);
    }

    /**
     * Get metadata values
     *
     * @return array
     */
    protected function getMetadataValues()
    {
        $rule = $this->coreRegistry->registry(\Magento\SalesRule\Model\RegistryConstants::CURRENT_SALES_RULE);
        return $this->metadataValueProvider->getMetadataValues($rule);
    }

    /**
     * @inheritdoc
     */
    public function getData()
    {
        if (isset($this->loadedData)) {
            return $this->loadedData;
        }
        $items = $this->collection->getItems();
        /** @var Rule $rule */
        foreach ($items as $rule) {
            $rule->load($rule->getId());
            $rule->setDiscountAmount($rule->getDiscountAmount() * 1);
            $rule->setDiscountQty($rule->getDiscountQty() * 1);

            $this->loadedData[$rule->getId()] = $rule->getData();
            $labels = $rule->getStoreLabels();
            $this->loadedData[$rule->getId()]['store_labels'] = $labels;
            $this->loadedData[$rule->getId()] = $this->normalizeDateFormat(
                $this->loadedData[$rule->getId()]
            );
        }
        $data = $this->dataPersistor->get('sale_rule');
        if (!empty($data)) {
            $rule = $this->collection->getNewEmptyItem();
            $rule->setData($data);
            $this->loadedData[$rule->getId()] = $rule->getData();
            $this->loadedData[$rule->getId()] = $this->normalizeDateFormat(
                $this->loadedData[$rule->getId()]
            );
            $this->dataPersistor->clear('sale_rule');
        }

        return $this->loadedData;
    }

    /**
     * Normalize date format by removing leading zeros from day and month
     *
     * @param array $data
     * @return array
     */
    private function normalizeDateFormat(array $data): array
    {
        $dateFields = ['from_date', 'to_date'];
        foreach ($dateFields as $field) {
            if (isset($data[$field]) && $data[$field]) {
                $data[$field] = $this->removeDateLeadingZeros($data[$field]);
            }
        }
        return $data;
    }

    /**
     * Remove leading zeros from date string (MM/DD/YYYY or DD/MM/YYYY format)
     *
     * @param string $dateString
     * @return string
     */
    private function removeDateLeadingZeros(string $dateString): string
    {
        // Handle various date formats by splitting on common separators
        $parts = preg_split('/[-\/\\.]/', $dateString);
        if (count($parts) < 3) {
            return $dateString;
        }

        // Remove leading zeros from each part, except the year
        $parts[0] = ltrim($parts[0], '0') ?: '0';
        $parts[1] = ltrim($parts[1], '0') ?: '0';

        return implode('/', $parts);
    }
}
