<?php

/**
 * @file bootstrap.php
 * @brief Builds the Pulse service container for web and command-line entry points.
 * @author Frank Willeke
 */

declare(strict_types=1);

use Pulse\Core\CsrfTokenManager;
use Pulse\Core\ConfigurationValidator;
use Pulse\Core\Database;
use Pulse\Core\Environment;
use Pulse\Core\EnvironmentFile;
use Pulse\Core\ErrorHandler;
use Pulse\Core\Logger;
use Pulse\Core\MarkdownRenderer;
use Pulse\Core\LanguageCatalog;
use Pulse\Core\WebsiteLanguagePreference;
use Pulse\Core\MigrationRunner;
use Pulse\Core\NotificationLanguage;
use Pulse\Core\PrivateFileStreamer;
use Pulse\Core\Request;
use Pulse\Core\Router;
use Pulse\Core\Session;
use Pulse\Core\Translator;
use Pulse\Core\TotpAlgorithm;
use Pulse\Core\View;
use Pulse\Mail\SmtpMailTransport;
use Pulse\Repositories\AccountRepository;
use Pulse\Repositories\ContactRepository;
use Pulse\Repositories\DocumentRepository;
use Pulse\Repositories\LoginThrottleRepository;
use Pulse\Repositories\MailQueueRepository;
use Pulse\Repositories\SystemStatusRepository;
use Pulse\Repositories\TotpCredentialRepository;
use Pulse\Repositories\MessageRepository;
use Pulse\Repositories\MonitorRepository;
use Pulse\Repositories\RecipientRepository;
use Pulse\Repositories\RecipientPortalRepository;
use Pulse\Repositories\SecurityCredentialRepository;
use Pulse\Repositories\UserRepository;
use Pulse\Services\AccountService;
use Pulse\Services\AuthService;
use Pulse\Services\DocumentService;
use Pulse\Services\DocumentPreviewService;
use Pulse\Services\EscalationService;
use Pulse\Services\EmergencyStopService;
use Pulse\Services\LoginThrottleService;
use Pulse\Services\MailQueueWorker;
use Pulse\Services\MonitorExecutionService;
use Pulse\Services\MonitorStatusService;
use Pulse\Services\MonitorStateMachine;
use Pulse\Services\NotificationComposer;
use Pulse\Services\NotificationScheduler;
use Pulse\Services\RecipientPortalArchiveBuilder;
use Pulse\Services\RecipientPortalService;
use Pulse\Services\SecurityChallengeService;
use Pulse\Services\SecurityAttemptThrottleService;
use Pulse\Services\PasskeyService;
use Pulse\Services\QuickCheckInService;
use Pulse\Services\TestNotificationService;
use Pulse\Services\TotpSecretProtector;
use Pulse\Services\TotpService;

$composerAutoloader = __DIR__ . '/vendor/autoload.php';

if (is_file($composerAutoloader))
{
	require_once $composerAutoloader;
}
else
{
	spl_autoload_register(function (string $class): void
	{
		$prefix = 'Pulse\\';

		if (!str_starts_with($class, $prefix))
		{
			return;
		}

		$file = __DIR__ . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

		if (is_file($file))
		{
			require_once $file;
		}
	});

	require_once __DIR__ . '/app/Core/helpers.php';
}

date_default_timezone_set('UTC');

$logger = new Logger(__DIR__ . '/storage/logs/app.log');
$errorHandler = new ErrorHandler($logger, false);
$errorHandler->Register();

Environment::Load(__DIR__ . '/.env');
$environmentFile = new EnvironmentFile(__DIR__ . '/.env');

$appConfig = require __DIR__ . '/config/app.php';
$languagePath = __DIR__ . '/app/Lang';
$languageCatalog = new LanguageCatalog($languagePath, 'en');
$appConfig['available_locales'] = $languageCatalog->Locales();
$dbConfig = require __DIR__ . '/config/database.php';
$errorHandler->SetDebug((bool)$appConfig['debug']);
ConfigurationValidator::Validate($appConfig, $dbConfig);
$versionFile = __DIR__ . '/config/version.php';
$appVersion = '';

if (is_file($versionFile))
{
	$generatedVersion = require $versionFile;
	$appVersion = is_string($generatedVersion) ? trim($generatedVersion) : '';
}

$request = Request::FromGlobals();
$markdownRenderer = new MarkdownRenderer();
$session = new Session((array)$appConfig['session']);
$isCli = PHP_SAPI === 'cli';
$isBackgroundRequest = defined('PULSE_BACKGROUND_REQUEST') && PULSE_BACKGROUND_REQUEST === true;

if (!$isCli && !$isBackgroundRequest)
{
	$session->Start();
}
$csrf = new CsrfTokenManager($session);

$database = new Database($dbConfig);
$migrationRunner = new MigrationRunner($database, __DIR__ . '/database/migrations');
// Never perform automatic migrations while a restore/update is paused or incomplete.
// The updater explicitly invokes MigrationRunner after staging replacement files.
$appliedMigrations = is_file(__DIR__ . '/storage/maintenance.lock') ? [] : $migrationRunner->Migrate();

if ($appliedMigrations !== [])
{
	$logger->Info('Applied database migrations', ['migrations' => $appliedMigrations]);
}

$router = new Router();
$view = new View(__DIR__ . '/app/Views');
$userRepository = new UserRepository($database);
$accountRepository = new AccountRepository($database);
$accountService = new AccountService($accountRepository, $appConfig);
$contactRepository = new ContactRepository($database);
$monitorRepository = new MonitorRepository($database);
$recipientRepository = new RecipientRepository($database);
$recipientPortalRepository = new RecipientPortalRepository($database);
$documentRepository = new DocumentRepository($database);
$messageRepository = new MessageRepository($database);
$mailQueueRepository = new MailQueueRepository($database);
$systemStatusRepository = new SystemStatusRepository($database);
$loginThrottleRepository = new LoginThrottleRepository($database);
$securityCredentialRepository = new SecurityCredentialRepository($database);
$totpCredentialRepository = new TotpCredentialRepository($database);
$securityChallengeService = new SecurityChallengeService($session);
$passkeyService = new PasskeyService($securityCredentialRepository, $securityChallengeService, $appConfig);
$quickCheckInService = new QuickCheckInService($database, $appConfig);
$loginThrottle = new LoginThrottleService($loginThrottleRepository, (array)$appConfig['security']);
$securityAttemptThrottle = new SecurityAttemptThrottleService($loginThrottleRepository, (array)$appConfig['security']);
$totpProtector = new TotpSecretProtector((string)$appConfig['security']['totp_encryption_key'], $environmentFile);
$totpService = new TotpService($totpCredentialRepository, new TotpAlgorithm(), $totpProtector, $session);
$monitorStateMachine = new MonitorStateMachine();
$monitorExecutionService = new MonitorExecutionService($database, $monitorStateMachine, $logger);
$monitorStatusService = new MonitorStatusService($database);
$auth = new AuthService($userRepository, $session, $logger);
$documentService = new DocumentService(
	$documentRepository,
	$monitorRepository,
	$logger,
	__DIR__ . '/storage/uploads/monitor-documents',
	(array)$appConfig['uploads']
);
$documentPreviewService = new DocumentPreviewService();
$privateFileStreamer = new PrivateFileStreamer();

$defaultLocale = (string)$appConfig['locale'];
$availableLocales = $languageCatalog->Locales();

if (!$languageCatalog->Has($defaultLocale))
{
	throw new RuntimeException('PULSE_DEFAULT_LOCALE does not have a matching app/Lang/' . $defaultLocale . '.php file.');
}

$notificationLanguage = new NotificationLanguage($availableLocales, $defaultLocale);
$cookieLocale = WebsiteLanguagePreference::Read();
$preferredLocale = is_string($cookieLocale) && in_array($cookieLocale, $availableLocales, true) ? $cookieLocale : $defaultLocale;
$locale = $isCli || $isBackgroundRequest ? $defaultLocale : $session->Get('locale', $preferredLocale);

if (!is_string($locale) || !in_array($locale, $availableLocales, true))
{
	$locale = $defaultLocale;
}

$translator = new Translator($languagePath, $locale, $languageCatalog->FallbackLocale());
$notificationComposer = new NotificationComposer($notificationLanguage, $languagePath, $appConfig);
$recipientPortalArchiveBuilder = new RecipientPortalArchiveBuilder($documentService);
$recipientPortalService = new RecipientPortalService(
	$recipientPortalRepository,
	$mailQueueRepository,
	$notificationComposer,
	$logger,
	(int)$appConfig['mail']['max_attempts']
);
$emergencyStopService = new EmergencyStopService($database, $monitorExecutionService, $logger);
$escalationService = new EscalationService(
	$database,
	$monitorStateMachine,
	$notificationComposer,
	$logger,
	(int)$appConfig['mail']['max_attempts']
);
$smtpConfig = (array)$appConfig['mail'];
$smtpConfig['base_url'] = (string)$appConfig['base_url'];
$mailTransport = new SmtpMailTransport($smtpConfig, $markdownRenderer);
$mailQueueWorker = new MailQueueWorker(
	$mailQueueRepository,
	$mailTransport,
	$logger,
	(int)$appConfig['mail']['lease_seconds'],
	(array)$appConfig['mail']['retry_delays_seconds']
);
$notificationScheduler = new NotificationScheduler(
	$database,
	$monitorExecutionService,
	$mailQueueRepository,
	$notificationComposer,
	$messageRepository,
	$quickCheckInService,
	$escalationService,
	$logger,
	(int)$appConfig['mail']['max_attempts']
);
$testNotificationService = new TestNotificationService(
	$mailQueueRepository,
	$notificationComposer,
	$mailQueueWorker,
	(bool)$appConfig['mail']['enabled'],
	(int)$appConfig['mail']['max_attempts']
);
setTranslator($translator);
setMarkdownRenderer($markdownRenderer);
setLanguageCatalog($languageCatalog);
setCsrfTokenManager($csrf);
setNotificationLanguageResolver($notificationLanguage);
setDisplayTimezone((string)$appConfig['display_timezone']);

$view->SetGlobals([
	'appName' => $appConfig['name'],
	'registrationSettings' => $accountService->RegistrationSettings(),
	'publicRegistrationEnabled' => (bool)$accountService->RegistrationSettings()['registration_enabled'],
	'appVersion' => $appVersion,
	'isAuthenticated' => $isCli || $isBackgroundRequest ? false : $auth->IsAuthenticated(),
	'currentUser' => $isCli || $isBackgroundRequest ? null : $auth->GetCurrentUser(),
	'locale' => $locale,
	'base_url' => $appConfig['base_url'],
	'currentTarget' => $request->Target(),
	'availableLocales' => $availableLocales,
	'locationReverseGeocodeUrl' => (string)$appConfig['location']['reverse_geocode_url'],
	'locationMapTileUrl' => (string)$appConfig['location']['map_tile_url'],
	'openStreetMapUrl' => (string)$appConfig['location']['openstreetmap_url'],
	'uploadMaximumBytes' => (int)$appConfig['uploads']['maximum_bytes'],
]);

return [
	'config' => $appConfig,
	'dbConfig' => $dbConfig,
	'environmentFile' => $environmentFile,
	'db' => $database,
	'appliedMigrations' => $appliedMigrations,
	'router' => $router,
	'view' => $view,
	'request' => $request,
	'session' => $session,
	'csrf' => $csrf,
	'userRepository' => $userRepository,
	'accountRepository' => $accountRepository,
	'accountService' => $accountService,
	'auth' => $auth,
	'translator' => $translator,
	'locale' => $locale,
	'languageCatalog' => $languageCatalog,
	'markdownRenderer' => $markdownRenderer,
	'notificationLanguage' => $notificationLanguage,
	'notificationComposer' => $notificationComposer,
	'recipientPortalService' => $recipientPortalService,
	'recipientPortalArchiveBuilder' => $recipientPortalArchiveBuilder,
	'logger' => $logger,
	'contactRepository' => $contactRepository,
	'monitorRepository' => $monitorRepository,
	'recipientRepository' => $recipientRepository,
	'recipientPortalRepository' => $recipientPortalRepository,
	'documentRepository' => $documentRepository,
	'messageRepository' => $messageRepository,
	'mailQueueRepository' => $mailQueueRepository,
	'systemStatusRepository' => $systemStatusRepository,
	'monitorExecutionService' => $monitorExecutionService,
	'monitorStatusService' => $monitorStatusService,
	'documentService' => $documentService,
	'documentPreviewService' => $documentPreviewService,
	'privateFileStreamer' => $privateFileStreamer,
	'loginThrottle' => $loginThrottle,
	'securityCredentialRepository' => $securityCredentialRepository,
	'totpCredentialRepository' => $totpCredentialRepository,
	'securityChallengeService' => $securityChallengeService,
	'passkeyService' => $passkeyService,
	'totpService' => $totpService,
	'securityAttemptThrottle' => $securityAttemptThrottle,
	'quickCheckInService' => $quickCheckInService,
	'mailQueueWorker' => $mailQueueWorker,
	'notificationScheduler' => $notificationScheduler,
	'escalationService' => $escalationService,
	'emergencyStopService' => $emergencyStopService,
	'testNotificationService' => $testNotificationService,
];
