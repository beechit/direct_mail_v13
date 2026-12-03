<?php

declare(strict_types=1);

namespace DirectMailTeam\DirectMail\Tests\Unit\Module;

use DirectMailTeam\DirectMail\Module\MainController;
use DirectMailTeam\DirectMail\Repository\PagesRepository;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class MainControllerTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    private mixed $previousBeUser = null;
    private bool $hadBeUser = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hadBeUser = array_key_exists('BE_USER', $GLOBALS);
        $this->previousBeUser = $GLOBALS['BE_USER'] ?? null;
    }

    protected function tearDown(): void
    {
        if ($this->hadBeUser) {
            $GLOBALS['BE_USER'] = $this->previousBeUser;
        } else {
            unset($GLOBALS['BE_USER']);
        }
        parent::tearDown();
    }

    #[Test]
    public function initPageAccessSetsAccessFalseWhenReadPageAccessReturnsFalse(): void
    {
        $beUser = $this->createMock(BackendUserAuthentication::class);
        $beUser->expects(self::once())
            ->method('getPagePermsClause')
            ->with(Permission::PAGE_SHOW)
            ->willReturn('pages.perms_everybody & 1 = 1');
        $GLOBALS['BE_USER'] = $beUser;

        $subject = $this->createSubject(pageId: 10, readPageAccessCallback: static fn(): false => false);
        $subject->callInitPageAccess();

        self::assertFalse($subject->getAccess());
        self::assertSame([], $subject->getPageinfo());
        self::assertSame('pages.perms_everybody & 1 = 1', $subject->getPermsClause());
    }

    #[Test]
    public function initPageAccessSetsAccessTrueAndPageinfoWhenReadPageAccessReturnsArray(): void
    {
        $beUser = $this->createMock(BackendUserAuthentication::class);
        $beUser->expects(self::once())
            ->method('getPagePermsClause')
            ->with(Permission::PAGE_SHOW)
            ->willReturn('1=1');
        $GLOBALS['BE_USER'] = $beUser;

        $pageRecord = ['uid' => 10, 'title' => 'Newsletter Folder', 'doktype' => 254, 'module' => 'dmail'];
        $subject = $this->createSubject(pageId: 10, readPageAccessCallback: static fn(): array => $pageRecord);
        $subject->callInitPageAccess();

        self::assertTrue($subject->getAccess());
        self::assertSame($pageRecord, $subject->getPageinfo());
        self::assertSame('1=1', $subject->getPermsClause());
    }

    #[Test]
    public function hasModuleAccessAllowsZeroIdForNonAdminAndDeniesInaccessiblePageId(): void
    {
        $subjectZeroId = $this->createSubject(pageId: 0, access: false);
        self::assertTrue($subjectZeroId->callHasModuleAccess());

        $subjectAllowedPage = $this->createSubject(pageId: 10, access: true);
        self::assertTrue($subjectAllowedPage->callHasModuleAccess());

        $subjectDeniedPage = $this->createSubject(pageId: 10, access: false);
        self::assertFalse($subjectDeniedPage->callHasModuleAccess());
    }

    #[Test]
    public function getDMPagesFiltersByPageShowReadPageAccess(): void
    {
        $beUser = $this->createMock(BackendUserAuthentication::class);
        $beUser->expects(self::once())
            ->method('getPagePermsClause')
            ->with(Permission::PAGE_SHOW)
            ->willReturn('pages.perms_groupid = 1');
        $GLOBALS['BE_USER'] = $beUser;

        $pagesRepository = $this->createStub(PagesRepository::class);
        $pagesRepository->method('getDMPages')->willReturn([
            ['uid' => 10, 'title' => 'Newsletter Folder'],
            ['uid' => 20, 'title' => 'Restricted Folder'],
        ]);
        GeneralUtility::addInstance(PagesRepository::class, $pagesRepository);

        $seenCalls = [];
        $subject = $this->createSubject(
            pageId: 0,
            readPageAccessCallback: static function (int $pageId, string $permsClause) use (&$seenCalls): array|false {
                $seenCalls[] = [$pageId, $permsClause];
                return $pageId === 10 ? ['uid' => 10, 'title' => 'Newsletter Folder'] : false;
            }
        );

        $links = $subject->callGetDMPages('directmail_module_directmail');

        self::assertSame(
            [
                [10, 'pages.perms_groupid = 1'],
                [20, 'pages.perms_groupid = 1'],
            ],
            $seenCalls
        );
        self::assertCount(1, $links);
        self::assertSame(10, $links[0]['id']);
        self::assertSame('Newsletter Folder', $links[0]['title']);
        self::assertSame('https://example.test/module/directmail?id=10', (string)$links[0]['url']);
    }

    /**
     * @param callable(int, string): (array|false)|null $readPageAccessCallback
     */
    private function createSubject(
        int $pageId = 0,
        bool $access = false,
        ?callable $readPageAccessCallback = null
    ): object {
        $moduleTemplateFactory = (new \ReflectionClass(ModuleTemplateFactory::class))->newInstanceWithoutConstructor();
        $iconFactory = $this->createStub(IconFactory::class);
        $pageRenderer = $this->createStub(PageRenderer::class);

        return new class (
            $moduleTemplateFactory,
            $iconFactory,
            $pageRenderer,
            $pageId,
            $access,
            $readPageAccessCallback
        ) extends MainController {
            protected readonly string $moduleName;

            /**
             * @param callable(int, string): (array|false)|null $readPageAccessCallback
             */
            public function __construct(
                ModuleTemplateFactory $moduleTemplateFactory,
                IconFactory $iconFactory,
                PageRenderer $pageRenderer,
                int $pageId,
                bool $access,
                private readonly mixed $readPageAccessCallback
            ) {
                $this->moduleTemplateFactory = $moduleTemplateFactory;
                $this->iconFactory = $iconFactory;
                $this->pageRenderer = $pageRenderer;
                $this->moduleName = 'directmail_module_directmail';
                $this->id = $pageId;
                $this->access = $access;
            }

            public function callInitPageAccess(): void
            {
                $this->initPageAccess();
            }

            public function callHasModuleAccess(): bool
            {
                return $this->hasModuleAccess();
            }

            public function callGetDMPages(string $moduleName): array
            {
                return $this->getDMPages($moduleName);
            }

            public function getAccess(): bool
            {
                return $this->access;
            }

            public function getPageinfo(): array
            {
                return $this->pageinfo;
            }

            public function getPermsClause(): string
            {
                return $this->perms_clause;
            }

            protected function readPageAccess(int $pageId, string $permsClause): array|false
            {
                if ($this->readPageAccessCallback !== null) {
                    return ($this->readPageAccessCallback)($pageId, $permsClause);
                }
                return false;
            }

            protected function buildUriFromRoute(string $name, array $parameters = []): UriInterface
            {
                return new Uri('https://example.test/module/directmail?id=' . ($parameters['id'] ?? 0));
            }
        };
    }
}
