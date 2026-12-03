<?php

declare(strict_types=1);

namespace DirectMailTeam\DirectMail\Tests\Unit\Module;

use DirectMailTeam\DirectMail\Module\ConfigurationController;
use DirectMailTeam\DirectMail\Module\DmailController;
use DirectMailTeam\DirectMail\Module\ImporterController;
use DirectMailTeam\DirectMail\Module\MailerEngineController;
use DirectMailTeam\DirectMail\Module\MainController;
use DirectMailTeam\DirectMail\Module\RecipientListController;
use DirectMailTeam\DirectMail\Module\StatisticsController;
use DirectMailTeam\DirectMail\Repository\PagesRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Backend\Template\Components\DocHeaderComponent;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Messaging\FlashMessageQueue;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\View\ViewInterface;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ModuleAccessTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    private mixed $previousBeUser = null;
    private bool $hadBeUser = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hadBeUser = array_key_exists('BE_USER', $GLOBALS);
        $this->previousBeUser = $GLOBALS['BE_USER'] ?? null;

        $beUser = $this->createStub(BackendUserAuthentication::class);
        $beUser->method('isAdmin')->willReturn(false);
        $beUser->method('getPagePermsClause')->willReturn('1=1');
        $GLOBALS['BE_USER'] = $beUser;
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

    public static function controllerProvider(): array
    {
        return [
            'DmailController' => [DmailController::class, 'Dmail'],
            'RecipientListController' => [RecipientListController::class, 'RecipientList'],
            'ImporterController' => [ImporterController::class, 'Importer'],
            'StatisticsController' => [StatisticsController::class, 'Statistics'],
            'MailerEngineController' => [MailerEngineController::class, 'MailerEngine'],
            'ConfigurationController' => [ConfigurationController::class, 'Configuration'],
        ];
    }

    #[Test]
    #[DataProvider('controllerProvider')]
    public function nonAdminWithZeroPageIdRendersModuleFolderPickerInsteadOfNoAccess(
        string $controllerClass,
        string $expectedTemplate
    ): void {
        $pagesRepository = $this->createStub(PagesRepository::class);
        $pagesRepository->method('getDMPages')->willReturn([]);
        GeneralUtility::addInstance(PagesRepository::class, $pagesRepository);

        $flashMessageQueue = new FlashMessageQueue('test');
        $controller = $this->createController($controllerClass, pageId: 0, access: false, flashMessageQueue: $flashMessageQueue);
        $moduleTemplate = $this->createModuleTemplate($expectedTemplate);

        $response = $controller->indexAction($moduleTemplate);

        self::assertSame(200, $response->getStatusCode());
        $messages = $flashMessageQueue->getAllMessages();
        self::assertCount(1, $messages);
        self::assertSame(ContextualFeedbackSeverity::WARNING, $messages[0]->getSeverity());
        self::assertStringEndsWith(':select_folder', $messages[0]->getMessage());
    }

    #[Test]
    #[DataProvider('controllerProvider')]
    public function nonAdminWithInaccessiblePageIdRendersNoAccess(
        string $controllerClass,
        string $expectedTemplate
    ): void {
        $flashMessageQueue = new FlashMessageQueue('test');
        $controller = $this->createController($controllerClass, pageId: 99, access: false, flashMessageQueue: $flashMessageQueue);
        $moduleTemplate = $this->createModuleTemplate('NoAccess');

        $response = $controller->indexAction($moduleTemplate);

        self::assertSame(200, $response->getStatusCode());
        $messages = $flashMessageQueue->getAllMessages();
        self::assertCount(1, $messages);
        self::assertSame(ContextualFeedbackSeverity::WARNING, $messages[0]->getSeverity());
        self::assertStringEndsWith(':mod.main.no_access', $messages[0]->getMessage());
    }

    private function createController(
        string $controllerClass,
        int $pageId,
        bool $access,
        FlashMessageQueue $flashMessageQueue
    ): MainController {
        $moduleTemplateFactory = (new \ReflectionClass(ModuleTemplateFactory::class))->newInstanceWithoutConstructor();
        $eventDispatcher = $this->createStub(EventDispatcherInterface::class);
        $iconFactory = $this->createStub(IconFactory::class);
        $pageRenderer = $this->createStub(PageRenderer::class);
        $languageService = $this->createStub(LanguageService::class);
        $languageService->method('sL')->willReturnArgument(0);

        $controller = match ($controllerClass) {
            DmailController::class => new DmailController(
                moduleTemplateFactory: $moduleTemplateFactory,
                eventDispatcher: $eventDispatcher,
                iconFactory: $iconFactory,
                pageRenderer: $pageRenderer,
                languageService: $languageService,
                id: $pageId,
                access: $access,
            ),
            RecipientListController::class => new RecipientListController(
                moduleTemplateFactory: $moduleTemplateFactory,
                eventDispatcher: $eventDispatcher,
                iconFactory: $iconFactory,
                pageRenderer: $pageRenderer,
                languageService: $languageService,
                id: $pageId,
                access: $access,
            ),
            ImporterController::class => new ImporterController(
                moduleTemplateFactory: $moduleTemplateFactory,
                eventDispatcher: $eventDispatcher,
                languageService: $languageService,
            ),
            StatisticsController::class => new StatisticsController(
                moduleTemplateFactory: $moduleTemplateFactory,
                iconFactory: $iconFactory,
                languageService: $languageService,
                id: $pageId,
                access: $access,
            ),
            MailerEngineController::class => new MailerEngineController(
                moduleTemplateFactory: $moduleTemplateFactory,
                iconFactory: $iconFactory,
                languageService: $languageService,
                id: $pageId,
                access: $access,
            ),
            ConfigurationController::class => new ConfigurationController(
                moduleTemplateFactory: $moduleTemplateFactory,
                iconFactory: $iconFactory,
                pageRenderer: $pageRenderer,
                languageService: $languageService,
                id: $pageId,
                access: $access,
            ),
            default => throw new \InvalidArgumentException('Unsupported controller: ' . $controllerClass),
        };

        if ($controller instanceof ImporterController) {
            $this->setProtectedProperty($controller, 'id', $pageId);
            $this->setProtectedProperty($controller, 'access', $access);
        }

        $this->setProtectedProperty($controller, 'flashMessageQueue', $flashMessageQueue);

        return $controller;
    }

    private function createModuleTemplate(string $expectedTemplate): ModuleTemplate
    {
        $moduleTemplate = (new \ReflectionClass(ModuleTemplate::class))->newInstanceWithoutConstructor();

        $view = $this->createMock(ViewInterface::class);
        $view->expects(self::once())
            ->method('render')
            ->with($expectedTemplate)
            ->willReturn('<html></html>');

        $pageRenderer = $this->createStub(PageRenderer::class);
        $pageRenderer->method('renderResponse')->willReturn(new HtmlResponse('<html></html>'));

        $docHeaderComponent = $this->createStub(DocHeaderComponent::class);
        $docHeaderComponent->method('docHeaderContent')->willReturn([]);

        $flashMessageService = $this->createStub(FlashMessageService::class);
        $flashMessageService->method('getMessageQueueByIdentifier')->willReturn(new FlashMessageQueue('notification'));

        $this->setProtectedProperty($moduleTemplate, 'view', $view);
        $this->setProtectedProperty($moduleTemplate, 'pageRenderer', $pageRenderer);
        $this->setProtectedProperty($moduleTemplate, 'docHeaderComponent', $docHeaderComponent);
        $this->setProtectedProperty($moduleTemplate, 'flashMessageQueue', new FlashMessageQueue('test'));
        $this->setProtectedProperty($moduleTemplate, 'flashMessageService', $flashMessageService);

        return $moduleTemplate;
    }

    private function setProtectedProperty(object $object, string $propertyName, mixed $value): void
    {
        $reflection = new \ReflectionObject($object);
        while (!$reflection->hasProperty($propertyName)) {
            $parent = $reflection->getParentClass();
            if ($parent === false) {
                throw new \RuntimeException(sprintf('Property %s not found on %s', $propertyName, $object::class));
            }
            $reflection = $parent;
        }
        $property = $reflection->getProperty($propertyName);
        $property->setValue($object, $value);
    }
}
