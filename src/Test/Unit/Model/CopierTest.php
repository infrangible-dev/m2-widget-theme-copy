<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\WidgetThemeCopy\Test\Unit\Model;

use ArrayIterator;
use Infrangible\WidgetThemeCopy\Model\Copier;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Theme\Model\ResourceModel\Theme\Collection as ThemeCollection;
use Magento\Theme\Model\ResourceModel\Theme\CollectionFactory as ThemeCollectionFactory;
use Magento\Theme\Model\Theme;
use Magento\Widget\Model\ResourceModel\Widget\Instance as InstanceResource;
use Magento\Widget\Model\ResourceModel\Widget\Instance\Collection as InstanceCollection;
use Magento\Widget\Model\ResourceModel\Widget\Instance\CollectionFactory as InstanceCollectionFactory;
use Magento\Widget\Model\Widget\Instance;
use Magento\Widget\Model\Widget\InstanceFactory;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

/**
 * Tests copying the widgets of the theme 3 to the theme 5, which already has a widget "Footer Links".
 */
#[AllowMockObjectsWithoutExpectations]
class CopierTest extends TestCase
{
    /** @var array<int, array<string, mixed>> the widgets in the database by ID */
    private array $widgets = [];

    /** @var list<array<string, mixed>> the data of the saved widgets */
    private array $saved = [];

    /** @var list<int> the IDs of the deleted widgets */
    private array $deleted = [];

    /** @var list<string> the cleaned cache types */
    private array $cleaned = [];

    /**
     * Creates the widgets: "Home Page" and "Footer Links" of theme 3, "Footer Links" of theme 5.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $homePage = [
            'page_id'         => '1',
            'page_group'      => 'pages',
            'layout_handle'   => 'cms_index_index',
            'block_reference' => 'content',
            'page_for'        => 'all',
            'entities'        => '',
            'page_template'   => 'widget/static_block/default.phtml'
        ];
        $footer = [
            'page_id'         => '2',
            'page_group'      => 'all_pages',
            'layout_handle'   => 'default',
            'block_reference' => 'footer',
            'page_for'        => 'all',
            'entities'        => '',
            'page_template'   => ''
        ];

        $this->widgets = [
            1 => $this->createWidgetData(1, 3, 'Home Page', $homePage),
            2 => $this->createWidgetData(2, 3, 'Footer Links', $footer),
            7 => $this->createWidgetData(7, 5, 'Footer Links', $footer)
        ];
    }

    /**
     * Returns the data of a CMS block widget.
     *
     * @param int $id
     * @param int $themeId
     * @param string $title
     * @param array<string, string> $pageGroup
     *
     * @return array<string, mixed>
     */
    private function createWidgetData(int $id, int $themeId, string $title, array $pageGroup): array
    {
        return [
            'instance_id'       => $id,
            'instance_type'     => 'Magento\Cms\Block\Widget\Block',
            'theme_id'          => $themeId,
            'title'             => $title,
            'store_ids'         => '0',
            'widget_parameters' => ['block_id' => (string)$id],
            'sort_order'        => '0',
            'page_groups'       => [$pageGroup]
        ];
    }

    /**
     * Returns a widget whose parameters are its data, without serializer.
     *
     * @return Instance
     */
    private function createInstance(): Instance
    {
        $instance = $this->getMockBuilder(Instance::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getWidgetParameters'])
            ->getMock();
        $instance->method('getWidgetParameters')->willReturnCallback(
            function () use ($instance): array {
                $parameters = $instance->getData('widget_parameters');

                return is_array($parameters) ? $parameters : [];
            }
        );

        return $instance;
    }

    /**
     * Returns the resource model of widgets that loads widgets from the widgets of the test and records saving and
     * deleting.
     *
     * @return InstanceResource
     */
    private function createInstanceResource(): InstanceResource
    {
        $resource = $this->createStub(InstanceResource::class);
        $resource->method('load')->willReturnCallback(
            function (Instance $instance, mixed $id) use ($resource): InstanceResource {
                $instance->setData(is_int($id) ? $this->widgets[ $id ] ?? [] : []);
                $instance->setId($id);

                return $resource;
            }
        );
        $resource->method('save')->willReturnCallback(
            function (Instance $instance) use ($resource): InstanceResource {
                $data = $instance->getData();
                $this->saved[] = is_array($data) ? $data : [];
                $instance->setId(100 + count($this->saved));

                return $resource;
            }
        );
        $resource->method('delete')->willReturnCallback(
            function (Instance $instance) use ($resource): InstanceResource {
                $id = $instance->getId();
                $this->deleted[] = is_numeric($id) ? (int)$id : 0;

                return $resource;
            }
        );

        return $resource;
    }

    /**
     * Returns a collection of widgets that lists the widgets of the theme it is filtered by.
     *
     * @return InstanceCollection
     */
    private function createInstanceCollection(): InstanceCollection
    {
        $themeId = null;

        $collection = $this->createStub(InstanceCollection::class);
        $collection->method('addFieldToFilter')->willReturnCallback(
            function (mixed $field, mixed $condition) use (&$themeId, $collection): InstanceCollection {
                if ($field === 'theme_id') {
                    $themeId = $condition;
                }

                return $collection;
            }
        );
        $collection->method('getIterator')->willReturnCallback(
            function () use (&$themeId): ArrayIterator {
                $items = [];

                foreach ($this->widgets as $id => $widget) {
                    if (is_scalar($themeId) && $widget[ 'theme_id' ] === (int)$themeId) {
                        $item = $this->createInstance();
                        $item->setId($id);
                        $items[] = $item;
                    }
                }

                return new ArrayIterator($items);
            }
        );

        return $collection;
    }

    /**
     * Returns the copier with the widgets and themes of the test.
     *
     * @return Copier
     */
    private function createCopier(): Copier
    {
        $themeCollection = $this->createStub(ThemeCollection::class);
        $themeCollection->method('getThemeByFullPath')->willReturnCallback(
            fn(string $fullPath): ThemeInterface => $this->createTheme(
                ['frontend/Magento/luma' => 3, 'frontend/Infrangible/luma-left' => 5][ $fullPath ] ?? null,
                $fullPath
            )
        );
        $themeCollectionFactory = $this->createStub(ThemeCollectionFactory::class);
        $themeCollectionFactory->method('create')->willReturn($themeCollection);

        $instanceCollectionFactory = $this->createStub(InstanceCollectionFactory::class);
        $instanceCollectionFactory->method('create')->willReturnCallback(
            fn(): InstanceCollection => $this->createInstanceCollection()
        );

        $instanceFactory = $this->createStub(InstanceFactory::class);
        $instanceFactory->method('create')->willReturnCallback(fn(): Instance => $this->createInstance());

        $cacheTypeList = $this->createStub(TypeListInterface::class);
        $cacheTypeList->method('cleanType')->willReturnCallback(
            function (string $typeCode): void {
                $this->cleaned[] = $typeCode;
            }
        );

        return new Copier(
            $themeCollectionFactory,
            $instanceCollectionFactory,
            $instanceFactory,
            $this->createInstanceResource(),
            $cacheTypeList
        );
    }

    /**
     * Returns a theme with the ID and the full path.
     *
     * @param int|null $id
     * @param string $fullPath
     *
     * @return ThemeInterface
     */
    private function createTheme(?int $id, string $fullPath): ThemeInterface
    {
        $theme = $this->getMockBuilder(Theme::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $theme->setId($id);
        $theme->setData('full_path', $fullPath);

        return $theme;
    }

    /**
     * Themes are found by their path with or without the area.
     *
     * @return void
     * @throws LocalizedException
     */
    public function testGetTheme(): void
    {
        $copier = $this->createCopier();

        $this->assertSame(3, $copier->getTheme('Magento/luma')->getId());
        $this->assertSame(5, $copier->getTheme('frontend/Infrangible/luma-left')->getId());
        $this->assertSame(5, $copier->getTheme(' /Infrangible/luma-left/ ')->getId());
    }

    /**
     * An unknown theme is an error.
     *
     * @return void
     * @throws LocalizedException
     */
    public function testUnknownTheme(): void
    {
        $this->expectException(LocalizedException::class);

        $this->createCopier()->getTheme('Vendor/unknown');
    }

    /**
     * The widgets of the source theme are copied with their page assignments; a widget that the target theme already
     * has is skipped. The caches of layouts, blocks and pages are cleaned.
     *
     * @return void
     * @throws \Exception
     */
    public function testCopy(): void
    {
        $copier = $this->createCopier();

        $results = $copier->copy($copier->getTheme('Magento/luma'), $copier->getTheme('Infrangible/luma-left'));

        $this->assertSame(
            [
                ['title' => 'Home Page', 'type' => 'Magento\Cms\Block\Widget\Block', 'id' => 101, 'status' => 'copied'],
                [
                    'title'  => 'Footer Links',
                    'type'   => 'Magento\Cms\Block\Widget\Block',
                    'id'     => null,
                    'status' => 'exists'
                ]
            ],
            $results
        );
        $this->assertCount(1, $this->saved);
        $this->assertSame(5, $this->saved[ 0 ][ 'theme_id' ]);
        $this->assertSame('Home Page', $this->saved[ 0 ][ 'title' ]);
        $this->assertSame(['block_id' => '1'], $this->saved[ 0 ][ 'widget_parameters' ]);
        $this->assertSame(
            [
                [
                    'page_group' => 'pages',
                    'pages'      => [
                        'page_id'       => 0,
                        'for'           => 'all',
                        'layout_handle' => 'cms_index_index',
                        'block'         => 'content',
                        'entities'      => '',
                        'template'      => 'widget/static_block/default.phtml'
                    ]
                ]
            ],
            $this->saved[ 0 ][ 'page_groups' ]
        );
        $this->assertSame([], $this->deleted);
        $this->assertSame(['layout', 'block_html', 'full_page'], $this->cleaned);
    }

    /**
     * With replacing, the widget of the target theme is deleted and the widget is copied again.
     *
     * @return void
     * @throws \Exception
     */
    public function testReplace(): void
    {
        $copier = $this->createCopier();

        $results = $copier->copy(
            $copier->getTheme('Magento/luma'),
            $copier->getTheme('Infrangible/luma-left'),
            false,
            true
        );

        $this->assertSame(['copied', 'copied'], array_column($results, 'status'));
        $this->assertCount(2, $this->saved);
        $this->assertSame([7], $this->deleted);
    }

    /**
     * A dry run changes nothing and cleans no cache.
     *
     * @return void
     * @throws \Exception
     */
    public function testDryRun(): void
    {
        $copier = $this->createCopier();

        $results = $copier->copy($copier->getTheme('Magento/luma'), $copier->getTheme('Infrangible/luma-left'), true);

        $this->assertSame(['copied', 'exists'], array_column($results, 'status'));
        $this->assertSame([], $this->saved);
        $this->assertSame([], $this->cleaned);
    }

    /**
     * Copying a theme to itself is an error.
     *
     * @return void
     * @throws \Exception
     */
    public function testSameTheme(): void
    {
        $copier = $this->createCopier();

        $this->expectException(LocalizedException::class);

        $copier->copy($copier->getTheme('Magento/luma'), $copier->getTheme('frontend/Magento/luma'));
    }
}
