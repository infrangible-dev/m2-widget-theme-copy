<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\WidgetThemeCopy\Model;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Theme\Model\ResourceModel\Theme\CollectionFactory as ThemeCollectionFactory;
use Magento\Widget\Model\ResourceModel\Widget\Instance as InstanceResource;
use Magento\Widget\Model\ResourceModel\Widget\Instance\CollectionFactory as InstanceCollectionFactory;
use Magento\Widget\Model\Widget\Instance;
use Magento\Widget\Model\Widget\InstanceFactory;

/**
 * Copies the widget instances of one theme to another theme, with their page assignments, as if they were saved in the
 * admin for the other theme.
 */
class Copier
{
    /** The widget was copied. */
    public const STATUS_COPIED = 'copied';

    /** The target theme already has a widget of the same type and title, it was not copied. */
    public const STATUS_EXISTS = 'exists';

    /** The caches that hold the layout updates and blocks of widgets. */
    private const CACHE_TYPES = ['layout', 'block_html', 'full_page'];

    /**
     * @param ThemeCollectionFactory $themeCollectionFactory
     * @param InstanceCollectionFactory $instanceCollectionFactory
     * @param InstanceFactory $instanceFactory
     * @param InstanceResource $instanceResource
     * @param TypeListInterface $cacheTypeList
     */
    public function __construct(
        protected ThemeCollectionFactory $themeCollectionFactory,
        protected InstanceCollectionFactory $instanceCollectionFactory,
        protected InstanceFactory $instanceFactory,
        protected InstanceResource $instanceResource,
        protected TypeListInterface $cacheTypeList
    ) {
    }

    /**
     * Returns the frontend theme with the path, for example "Magento/luma" or "frontend/Magento/luma".
     *
     * @param string $path
     *
     * @return ThemeInterface
     * @throws LocalizedException if there is no such theme
     */
    public function getTheme(string $path): ThemeInterface
    {
        $path = trim($path, '/ ');
        $fullPath = str_contains($path, ThemeInterface::PATH_SEPARATOR . 'frontend' . ThemeInterface::PATH_SEPARATOR) ||
            str_starts_with($path, 'frontend' . ThemeInterface::PATH_SEPARATOR) ?
            $path : 'frontend' . ThemeInterface::PATH_SEPARATOR . $path;

        $theme = $this->themeCollectionFactory->create()->getThemeByFullPath($fullPath);

        if (! $theme->getId()) {
            throw new LocalizedException(__('There is no theme %1.', $fullPath));
        }

        return $theme;
    }

    /**
     * Copies the widgets of the source theme to the target theme.
     *
     * Widgets of the target theme with the same type and title as a widget of the source theme are kept, the widget is
     * not copied again, unless $replaceExisting is set: then they are deleted and the widget is copied. With $dryRun
     * nothing is changed, the result lists what would be done.
     *
     * @param ThemeInterface $source
     * @param ThemeInterface $target
     * @param bool $dryRun
     * @param bool $replaceExisting
     *
     * @return list<array{title: string, type: string, status: string, id: int|null}>
     * @throws LocalizedException if both themes are the same
     * @throws \Exception if a widget could not be saved or deleted
     */
    public function copy(
        ThemeInterface $source,
        ThemeInterface $target,
        bool $dryRun = false,
        bool $replaceExisting = false
    ): array {
        if ((string)$source->getId() === (string)$target->getId()) {
            throw new LocalizedException(__('The source and the target theme are the same.'));
        }

        $existing = [];

        foreach ($this->getInstances($target) as $instance) {
            $existing[ $this->getKey($instance) ][] = $instance;
        }

        $results = [];

        foreach ($this->getInstances($source) as $instance) {
            $key = $this->getKey($instance);
            $result = ['title' => $this->getTitle($instance), 'type' => $instance->getType(), 'id' => null];

            if (isset($existing[ $key ]) && ! $replaceExisting) {
                $results[] = $result + ['status' => self::STATUS_EXISTS];

                continue;
            }

            if (! $dryRun) {
                foreach ($existing[ $key ] ?? [] as $existingInstance) {
                    $this->instanceResource->delete($existingInstance);
                }

                $result[ 'id' ] = $this->copyInstance($instance, $target);
            }

            $results[] = $result + ['status' => self::STATUS_COPIED];
        }

        if (! $dryRun && count($results) > 0) {
            foreach (self::CACHE_TYPES as $cacheType) {
                $this->cacheTypeList->cleanType($cacheType);
            }
        }

        return $results;
    }

    /**
     * Saves a copy of the widget for the theme and returns its ID.
     *
     * @param Instance $instance
     * @param ThemeInterface $theme
     *
     * @return int
     * @throws \Exception if the widget could not be saved
     */
    private function copyInstance(Instance $instance, ThemeInterface $theme): int
    {
        $copy = $this->instanceFactory->create();

        $copy->setType($instance->getType());
        $copy->setData('theme_id', $theme->getId());
        $copy->setData('title', $instance->getData('title'));
        $copy->setData('store_ids', $instance->getStoreIds());
        $copy->setData('widget_parameters', $instance->getWidgetParameters());
        $copy->setData('sort_order', $instance->getData('sort_order'));
        $copy->setData('page_groups', $this->getPageGroups($instance));
        $this->instanceResource->save($copy);

        $id = $copy->getId();

        return is_numeric($id) ? (int)$id : 0;
    }

    /**
     * Returns the page assignments of the widget in the format of the form of the admin.
     *
     * The widget converts them to layout updates of its theme when it is saved.
     *
     * @param Instance $instance
     *
     * @return list<array<string, mixed>>
     */
    public function getPageGroups(Instance $instance): array
    {
        $pageGroups = [];

        $instancePageGroups = $instance->getData('page_groups');

        foreach (is_array($instancePageGroups) ? $instancePageGroups : [] as $pageGroup) {
            if (! is_array($pageGroup) || ! is_string($pageGroup[ 'page_group' ] ?? null)) {
                continue;
            }

            $pageGroups[] = [
                'page_group'              => $pageGroup[ 'page_group' ],
                $pageGroup[ 'page_group' ] => [
                    'page_id'       => 0,
                    'for'           => $pageGroup[ 'page_for' ] ?? Instance::ALL_ENTITIES,
                    'layout_handle' => $pageGroup[ 'layout_handle' ] ?? '',
                    'block'         => $pageGroup[ 'block_reference' ] ?? '',
                    'entities'      => $pageGroup[ 'entities' ] ?? '',
                    'template'      => $pageGroup[ 'page_template' ] ?? ''
                ]
            ];
        }

        return $pageGroups;
    }

    /**
     * Returns the widgets of the theme, with their page assignments.
     *
     * @param ThemeInterface $theme
     *
     * @return list<Instance>
     */
    private function getInstances(ThemeInterface $theme): array
    {
        $collection = $this->instanceCollectionFactory->create();
        $collection->addFieldToFilter('theme_id', (string)$theme->getId());
        $collection->setOrder('instance_id', 'ASC');

        $instances = [];

        foreach ($collection as $item) {
            $id = $item instanceof Instance ? $item->getId() : null;

            if (! is_numeric($id)) {
                continue;
            }

            // the collection does not load the page assignments
            $instance = $this->instanceFactory->create();
            $this->instanceResource->load($instance, (int)$id);

            $instances[] = $instance;
        }

        return $instances;
    }

    /**
     * Returns the key that identifies a widget across themes: its type and title.
     *
     * @param Instance $instance
     *
     * @return string
     */
    private function getKey(Instance $instance): string
    {
        return $instance->getType() . "\n" . $this->getTitle($instance);
    }

    /**
     * Returns the title of the widget.
     *
     * @param Instance $instance
     *
     * @return string
     */
    private function getTitle(Instance $instance): string
    {
        $title = $instance->getData('title');

        return is_scalar($title) ? (string)$title : '';
    }
}
