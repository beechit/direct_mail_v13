<?php

declare(strict_types=1);

namespace DirectMailTeam\DirectMail\Tests\Unit\Module;

/*
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

use DirectMailTeam\DirectMail\Module\DmailController;
use DirectMailTeam\DirectMail\Repository\PagesRepository;
use Doctrine\DBAL\Result;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Expression\ExpressionBuilder;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\QueryRestrictionContainerInterface;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManager;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class DmailControllerTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    private mixed $previousTca = null;
    private bool $hadTca = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hadTca = array_key_exists('TCA', $GLOBALS);
        $this->previousTca = $GLOBALS['TCA'] ?? null;
        $GLOBALS['TCA'] = [
            'pages' => ['ctrl' => []],
            'sys_dmail' => [
                'columns' => [
                    'sendOptions' => [
                        'config' => [
                            'default' => 3,
                        ],
                    ],
                ],
            ],
        ];
    }

    protected function tearDown(): void
    {
        if ($this->hadTca) {
            $GLOBALS['TCA'] = $this->previousTca;
        } else {
            unset($GLOBALS['TCA']);
        }
        parent::tearDown();
    }

    #[Test]
    public function createDirectMailRecordFromPageAppendsLangParamWhenHtmlParamsIsUndefined(): void
    {
        $this->registerSiteFinderStub();
        $this->registerPagesQueryStub([
            'uid' => 42,
            'doktype' => 1,
            'title' => 'Default Newsletter',
        ]);

        $pagesRepository = $this->createMock(PagesRepository::class);
        $pagesRepository->expects(self::once())
            ->method('selectTitleTranslatedPage')
            ->with(42, 1)
            ->willReturn('Translated Newsletter');
        GeneralUtility::addInstance(PagesRepository::class, $pagesRepository);

        $this->registerConfigurationManagerStub();

        $capturedData = [];
        $dataHandler = $this->createMock(DataHandler::class);
        $dataHandler->substNEWwithIDs = ['NEW' => 123];
        $dataHandler->expects(self::once())
            ->method('start')
            ->willReturnCallback(static function (array $data) use (&$capturedData): void {
                $capturedData = $data;
            });
        $dataHandler->expects(self::once())->method('process_datamap');
        GeneralUtility::addInstance(DataHandler::class, $dataHandler);

        $subject = $this->createSubject();
        $result = $subject->createDirectMailRecordFromPage(
            42,
            [
                'pid' => 10,
                'from_email' => 'sender@example.com',
                'plainParams' => '&type=99',
            ],
            1
        );

        self::assertSame(123, $result);
        self::assertSame('&type=99&L=1', $capturedData['sys_dmail']['NEW']['plainParams']);
        self::assertSame('&L=1', $capturedData['sys_dmail']['NEW']['HTMLParams']);
        self::assertSame('Translated Newsletter', $capturedData['sys_dmail']['NEW']['subject']);
    }

    #[Test]
    public function createDirectMailRecordFromPageAppendsCustomLangParamWhenBothHtmlAndPlainParamsAreUndefined(): void
    {
        $this->registerSiteFinderStub();
        $this->registerPagesQueryStub([
            'uid' => 42,
            'doktype' => 1,
            'title' => 'Default Newsletter',
        ]);

        $pagesRepository = $this->createMock(PagesRepository::class);
        $pagesRepository->expects(self::once())
            ->method('selectTitleTranslatedPage')
            ->with(42, 2)
            ->willReturn(false);
        GeneralUtility::addInstance(PagesRepository::class, $pagesRepository);

        $this->registerConfigurationManagerStub();

        $capturedData = [];
        $dataHandler = $this->createMock(DataHandler::class);
        $dataHandler->substNEWwithIDs = ['NEW' => 456];
        $dataHandler->expects(self::once())
            ->method('start')
            ->willReturnCallback(static function (array $data) use (&$capturedData): void {
                $capturedData = $data;
            });
        $dataHandler->expects(self::once())->method('process_datamap');
        GeneralUtility::addInstance(DataHandler::class, $dataHandler);

        $subject = $this->createSubject();
        $result = $subject->createDirectMailRecordFromPage(
            42,
            [
                'pid' => 10,
                'langParams.' => [
                    2 => '&L=2&custom=1',
                ],
            ],
            2
        );

        self::assertSame(456, $result);
        self::assertSame('&L=2&custom=1', $capturedData['sys_dmail']['NEW']['plainParams']);
        self::assertSame('&L=2&custom=1', $capturedData['sys_dmail']['NEW']['HTMLParams']);
        self::assertSame('Default Newsletter', $capturedData['sys_dmail']['NEW']['subject']);
    }

    #[Test]
    public function createDirectMailRecordFromPageDoesNotModifyParamsForDefaultLanguage(): void
    {
        $this->registerSiteFinderStub();
        $this->registerPagesQueryStub([
            'uid' => 42,
            'doktype' => 1,
            'title' => 'Default Newsletter',
        ]);
        $this->registerConfigurationManagerStub();

        $capturedData = [];
        $dataHandler = $this->createMock(DataHandler::class);
        $dataHandler->substNEWwithIDs = ['NEW' => 789];
        $dataHandler->expects(self::once())
            ->method('start')
            ->willReturnCallback(static function (array $data) use (&$capturedData): void {
                $capturedData = $data;
            });
        $dataHandler->expects(self::once())->method('process_datamap');
        GeneralUtility::addInstance(DataHandler::class, $dataHandler);

        $subject = $this->createSubject();
        $result = $subject->createDirectMailRecordFromPage(
            42,
            [
                'pid' => 10,
                'plainParams' => '&type=99',
            ],
            0
        );

        self::assertSame(789, $result);
        self::assertSame('&type=99', $capturedData['sys_dmail']['NEW']['plainParams']);
        self::assertArrayNotHasKey('HTMLParams', $capturedData['sys_dmail']['NEW']);
    }

    #[Test]
    public function createDirectMailRecordFromPageReturnsFalseWhenPageRecordDoesNotExist(): void
    {
        $this->registerSiteFinderStub();
        $this->registerPagesQueryStub(false);

        $subject = $this->createSubject();
        $result = $subject->createDirectMailRecordFromPage(
            999,
            [
                'pid' => 10,
            ],
            1
        );

        self::assertFalse($result);
    }

    private function createSubject(): DmailController
    {
        $moduleTemplateFactory = (new \ReflectionClass(ModuleTemplateFactory::class))->newInstanceWithoutConstructor();
        $eventDispatcher = $this->createStub(EventDispatcherInterface::class);
        $iconFactory = $this->createStub(IconFactory::class);
        $pageRenderer = $this->createStub(PageRenderer::class);

        return new DmailController(
            moduleTemplateFactory: $moduleTemplateFactory,
            eventDispatcher: $eventDispatcher,
            iconFactory: $iconFactory,
            pageRenderer: $pageRenderer,
        );
    }

    private function registerSiteFinderStub(): void
    {
        $siteFinder = $this->createStub(SiteFinder::class);
        $siteFinder->method('getAllSites')->willReturn([]);
        GeneralUtility::addInstance(SiteFinder::class, $siteFinder);
    }

    /**
     * @param array<string, mixed>|false $record
     */
    private function registerPagesQueryStub(array|false $record): void
    {
        $result = $this->createStub(Result::class);
        $result->method('fetchAssociative')->willReturn($record);

        $restrictions = $this->createStub(QueryRestrictionContainerInterface::class);
        $restrictions->method('removeAll')->willReturnSelf();
        $restrictions->method('add')->willReturnSelf();

        $expr = $this->createStub(ExpressionBuilder::class);
        $expr->method('eq')->willReturn('uid = 42');

        $queryBuilder = $this->createStub(QueryBuilder::class);
        $queryBuilder->method('getRestrictions')->willReturn($restrictions);
        $queryBuilder->method('select')->willReturnSelf();
        $queryBuilder->method('from')->willReturnSelf();
        $queryBuilder->method('where')->willReturnSelf();
        $queryBuilder->method('expr')->willReturn($expr);
        $queryBuilder->method('createNamedParameter')->willReturn(':dcValue1');
        $queryBuilder->method('executeQuery')->willReturn($result);

        $connectionPool = $this->createStub(ConnectionPool::class);
        $connectionPool->method('getQueryBuilderForTable')->willReturn($queryBuilder);
        GeneralUtility::addInstance(ConnectionPool::class, $connectionPool);
    }

    private function registerConfigurationManagerStub(): void
    {
        $configurationManager = $this->createStub(ConfigurationManager::class);
        $configurationManager->method('getConfiguration')
            ->willReturn(['config.' => ['metaCharset' => 'utf-8']]);
        GeneralUtility::setSingletonInstance(ConfigurationManager::class, $configurationManager);
    }
}
