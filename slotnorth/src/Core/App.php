<?php

declare(strict_types=1);

namespace SlotNorth\Core;

use SlotNorth\Core\Middleware\ClinicMiddleware;
use SlotNorth\Core\Middleware\CsrfMiddleware;
use SlotNorth\Core\Middleware\LanguageMiddleware;
use SlotNorth\Core\Middleware\Middleware;
use SlotNorth\Core\Middleware\RoleMiddleware;
use SlotNorth\Core\Middleware\SessionMiddleware;
use SlotNorth\Integrations\Mail\DemoMailer;
use SlotNorth\Integrations\Mail\Mailer;
use SlotNorth\Integrations\Mail\SmtpMailer;
use SlotNorth\Integrations\Payments\DemoGateway;
use SlotNorth\Integrations\Payments\PaymentGateway;
use SlotNorth\Integrations\Payments\StripeGateway;
use SlotNorth\Integrations\Sms\DemoSmsSender;
use SlotNorth\Integrations\Sms\SmsSender;
use SlotNorth\Integrations\Sms\TwilioSender;
use SlotNorth\Integrations\Translation\DemoTranslator;
use SlotNorth\Integrations\Translation\Translator;
use SlotNorth\Repositories;
use SlotNorth\Security\AuditLog;
use SlotNorth\Security\Crypto;
use SlotNorth\Security\Csrf;
use SlotNorth\Security\NativeSessionStore;
use SlotNorth\Security\Password;
use SlotNorth\Security\RateLimiter;
use SlotNorth\Security\Session;
use SlotNorth\Security\SessionStore;
use SlotNorth\Security\SignedLink;
use SlotNorth\Services;
use SlotNorth\Services\Notifier;

/** Builds each service once, when it is first needed. */
final class App
{
    public const VERSION = '2.0.1';

    /** @var array<string, object> */
    private array $made = [];

    /** @var array<string, mixed>|null */
    private ?array $country = null;

    /** @var array<string, mixed>|null */
    private ?array $plans = null;

    /**
     * @param string $root the private slotnorth folder
     * @param list<Route>|null $routes tests may add their own
     * @param list<string> $extraTemplates more template folders, for tests
     */
    public function __construct(
        public readonly Config $config,
        public readonly string $root,
        private readonly Clock $clock = new Clock(),
        private readonly ?SessionStore $sessionStore = null,
        private readonly ?array $routes = null,
        private readonly array $extraTemplates = [],
        private readonly ?string $storage = null,
    ) {
    }

    public function clock(): Clock
    {
        return $this->clock;
    }

    public function storage(string $path): string
    {
        return ($this->storage ?? $this->root . '/storage') . '/' . $path;
    }

    public function lang(): Lang
    {
        return $this->once(Lang::class, fn () => new Lang($this->root . '/lang'));
    }

    public function router(): Router
    {
        return $this->once(Router::class, fn () => new Router(array_values(array_filter(
            $this->routes ?? require $this->root . '/config/routes.php',
            fn (Route $route) => !$route->demoOnly || $this->config->isDemo(),
        ))));
    }

    public function logger(): Logger
    {
        return $this->once(Logger::class, fn () => new Logger($this->storage('logs'), $this->clock));
    }

    public function db(): Db
    {
        return $this->once(Db::class, fn () => new Db(
            $this->config->string('db.host'),
            $this->config->string('db.name'),
            $this->config->string('db.user'),
            $this->config->string('db.password'),
        ));
    }

    public function crypto(): Crypto
    {
        return $this->once(Crypto::class, fn () => new Crypto($this->encryptionKeys()));
    }

    /** Old keys still open old values; new values use app.key. @return array<int, string> version => key */
    private function encryptionKeys(): array
    {
        $keys = [];
        foreach ((array) $this->config->get('app.old_keys') as $old) {
            $keys[count($keys) + 1] = (string) base64_decode((string) $old, true);
        }
        $keys[count($keys) + 1] = $this->config->key('app.key');

        return $keys;
    }

    public function links(): SignedLink
    {
        return $this->once(SignedLink::class, fn () => new SignedLink($this->config->key('app.link_key'), $this->clock));
    }

    public function limiter(): RateLimiter
    {
        return $this->once(RateLimiter::class, fn () => new RateLimiter($this->db(), $this->clock, $this->config->key('app.hash_key')));
    }

    public function audit(): AuditLog
    {
        return $this->once(AuditLog::class, fn () => new AuditLog($this->db(), $this->clock, $this->storage('cache/audit_head.json')));
    }

    public function session(): Session
    {
        return $this->once(Session::class, fn () => new Session(
            $this->sessionStore ?? new NativeSessionStore($this->storage('sessions')),
            $this->clock,
            $this->crypto(),
        ));
    }

    public function csrf(): Csrf
    {
        return $this->once(Csrf::class, fn () => new Csrf($this->config->origin()));
    }

    public function notifier(): Notifier
    {
        return $this->once(Notifier::class, fn () => new Notifier($this->notifications(), $this->crypto(), $this->clock));
    }

    public function users(): Repositories\UserRepository
    {
        return $this->once(Repositories\UserRepository::class, fn () => new Repositories\UserRepository($this->db()));
    }

    public function memberships(): Repositories\MembershipRepository
    {
        return $this->once(Repositories\MembershipRepository::class, fn () => new Repositories\MembershipRepository($this->db()));
    }

    public function authTokens(): Repositories\AuthTokenRepository
    {
        return $this->once(Repositories\AuthTokenRepository::class, fn () => new Repositories\AuthTokenRepository($this->db()));
    }

    public function notifications(): Repositories\NotificationRepository
    {
        return $this->once(Repositories\NotificationRepository::class, fn () => new Repositories\NotificationRepository($this->db()));
    }

    public function cronRuns(): Repositories\CronRunRepository
    {
        return $this->once(Repositories\CronRunRepository::class, fn () => new Repositories\CronRunRepository($this->db()));
    }

    public function clinics(): Repositories\ClinicRepository
    {
        return $this->once(Repositories\ClinicRepository::class, fn () => new Repositories\ClinicRepository($this->db()));
    }

    public function practitioners(): Repositories\PractitionerRepository
    {
        return $this->once(Repositories\PractitionerRepository::class, fn () => new Repositories\PractitionerRepository($this->db()));
    }

    public function consents(): Repositories\ConsentRepository
    {
        return $this->once(Repositories\ConsentRepository::class, fn () => new Repositories\ConsentRepository($this->db()));
    }

    public function subscriptions(): Repositories\SubscriptionRepository
    {
        return $this->once(Repositories\SubscriptionRepository::class, fn () => new Repositories\SubscriptionRepository($this->db()));
    }

    public function services(): Repositories\ServiceRepository
    {
        return $this->once(Repositories\ServiceRepository::class, fn () => new Repositories\ServiceRepository($this->db()));
    }

    public function hours(): Repositories\HoursRepository
    {
        return $this->once(Repositories\HoursRepository::class, fn () => new Repositories\HoursRepository($this->db()));
    }

    public function appointments(): Repositories\AppointmentRepository
    {
        return $this->once(Repositories\AppointmentRepository::class, fn () => new Repositories\AppointmentRepository($this->db()));
    }

    public function patients(): Repositories\PatientRepository
    {
        return $this->once(Repositories\PatientRepository::class, fn () => new Repositories\PatientRepository($this->db()));
    }

    public function forms(): Repositories\FormRepository
    {
        return $this->once(Repositories\FormRepository::class, fn () => new Repositories\FormRepository($this->db()));
    }

    public function waitlistEntries(): Repositories\WaitlistRepository
    {
        return $this->once(Repositories\WaitlistRepository::class, fn () => new Repositories\WaitlistRepository($this->db()));
    }

    public function privacyRequests(): Repositories\PrivacyRequestRepository
    {
        return $this->once(Repositories\PrivacyRequestRepository::class, fn () => new Repositories\PrivacyRequestRepository($this->db()));
    }

    public function exports(): Repositories\ExportRepository
    {
        return $this->once(Repositories\ExportRepository::class, fn () => new Repositories\ExportRepository($this->db()));
    }

    public function tickets(): Repositories\TicketRepository
    {
        return $this->once(Repositories\TicketRepository::class, fn () => new Repositories\TicketRepository($this->db()));
    }

    public function contentPages(): Repositories\ContentRepository
    {
        return $this->once(Repositories\ContentRepository::class, fn () => new Repositories\ContentRepository($this->db()));
    }

    public function accounts(): Services\Accounts
    {
        return $this->once(Services\Accounts::class, fn () => new Services\Accounts($this));
    }

    public function content(): Services\Content
    {
        return $this->once(Services\Content::class, fn () => new Services\Content($this));
    }

    public function availability(): Services\Availability
    {
        return $this->once(Services\Availability::class, fn () => new Services\Availability($this));
    }

    public function booking(): Services\Booking
    {
        return $this->once(Services\Booking::class, fn () => new Services\Booking($this));
    }

    public function patientRecords(): Services\Patients
    {
        return $this->once(Services\Patients::class, fn () => new Services\Patients($this));
    }

    public function reminders(): Services\Reminders
    {
        return $this->once(Services\Reminders::class, fn () => new Services\Reminders($this));
    }

    public function messages(): Services\Messages
    {
        return $this->once(Services\Messages::class, fn () => new Services\Messages($this));
    }

    public function formService(): Services\Forms
    {
        return $this->once(Services\Forms::class, fn () => new Services\Forms($this));
    }

    public function formEditor(): Services\FormEditor
    {
        return $this->once(Services\FormEditor::class, fn () => new Services\FormEditor($this));
    }

    public function formDocument(): Services\FormDocument
    {
        return $this->once(Services\FormDocument::class, fn () => new Services\FormDocument($this));
    }

    public function waitlist(): Services\Waitlist
    {
        return $this->once(Services\Waitlist::class, fn () => new Services\Waitlist($this));
    }

    public function reports(): Services\Reports
    {
        return $this->once(Services\Reports::class, fn () => new Services\Reports($this));
    }

    public function exporter(): Services\Exporter
    {
        return $this->once(Services\Exporter::class, fn () => new Services\Exporter($this));
    }

    public function privacy(): Services\Privacy
    {
        return $this->once(Services\Privacy::class, fn () => new Services\Privacy($this));
    }

    public function billing(): Services\Billing
    {
        return $this->once(Services\Billing::class, fn () => new Services\Billing($this));
    }

    public function demo(): Services\Demo
    {
        return $this->once(Services\Demo::class, fn () => new Services\Demo($this));
    }

    public function auditRows(): Repositories\AuditRepository
    {
        return $this->once(Repositories\AuditRepository::class, fn () => new Repositories\AuditRepository($this->db()));
    }

    public function support(): Services\Support
    {
        return $this->once(Services\Support::class, fn () => new Services\Support($this));
    }

    public function health(): Services\Health
    {
        return $this->once(Services\Health::class, fn () => new Services\Health($this));
    }

    public function backup(): Services\Backup
    {
        return $this->once(Services\Backup::class, fn () => new Services\Backup($this));
    }

    public function care(): Repositories\CareRepository
    {
        return $this->once(Repositories\CareRepository::class, fn () => new Repositories\CareRepository($this->db()));
    }

    public function invoices(): Repositories\InvoiceRepository
    {
        return $this->once(Repositories\InvoiceRepository::class, fn () => new Repositories\InvoiceRepository($this->db()));
    }

    public function careNotes(): Services\Care
    {
        return $this->once(Services\Care::class, fn () => new Services\Care($this));
    }

    public function money(): Services\Money
    {
        return $this->once(Services\Money::class, fn () => new Services\Money($this));
    }

    public function agent(): Services\Agent
    {
        return $this->once(Services\Agent::class, fn () => new Services\Agent($this));
    }

    public function demoExtras(): Services\DemoExtras
    {
        return $this->once(Services\DemoExtras::class, fn () => new Services\DemoExtras($this));
    }

    public function simulator(): Services\Simulator
    {
        return $this->once(Services\Simulator::class, fn () => new Services\Simulator($this));
    }

    public function insights(): Services\Insights
    {
        return $this->once(Services\Insights::class, fn () => new Services\Insights($this));
    }

    public function translator(): Translator
    {
        return $this->once(Translator::class, fn () => new DemoTranslator($this->db()));
    }

    public function mailer(): Mailer
    {
        return $this->once(Mailer::class, fn () => $this->config->isDemo() ? new DemoMailer() : new SmtpMailer($this->config));
    }

    public function smsSender(): SmsSender
    {
        return $this->once(SmsSender::class, fn () => $this->config->isDemo() ? new DemoSmsSender() : new TwilioSender($this->config));
    }

    public function payments(): PaymentGateway
    {
        return $this->once(PaymentGateway::class, fn () => $this->config->isDemo() ? new DemoGateway($this->config->string('app.url')) : new StripeGateway($this->config));
    }

    /** Tests replace an outside service with a stand-in. */
    public function replace(string $class, object $with): void
    {
        $this->made[$class] = $with;
    }

    /** Compared against when an email has no account, so that both cases take the same time. */
    public function dummyHash(): string
    {
        $file = $this->storage('cache/dummy_hash');
        if (!is_file($file)) {
            file_put_contents($file, Password::unusable());
        }

        return (string) file_get_contents($file);
    }

    /** @return list<Middleware> in the order given in section 8 */
    public function middleware(): array
    {
        return [
            new LanguageMiddleware(),
            new SessionMiddleware($this->session()),
            new CsrfMiddleware($this->csrf(), $this->session()),
            new ClinicMiddleware($this),
            new RoleMiddleware($this),
        ];
    }

    public function view(): View
    {
        return $this->once(View::class, fn () => new View(
            [$this->root . '/templates', ...$this->extraTemplates],
            $this->lang(),
            $this->router(),
            $this->config->string('app.url'),
            $this->config->isDemo(),
            self::VERSION,
            $this->format(),
        ));
    }

    public function format(): Format
    {
        return $this->once(Format::class, fn () => self::formatFor($this->root));
    }

    private static function formatFor(string $root): Format
    {
        $country = require $root . '/config/countries/ca.php';

        return new Format($country['formats'], $country['currency']);
    }

    /** @return array<string, mixed> everything in config/countries/ca.php */
    public function country(): array
    {
        return $this->country ??= require $this->root . '/config/countries/ca.php';
    }

    /** @return array<string, mixed> everything in config/plans.php */
    public function plans(): array
    {
        return $this->plans ??= require $this->root . '/config/plans.php';
    }

    /**
     * Renders a normal page.
     *
     * @param array<string, mixed> $data
     * @param Input|null $input when given, its messages are shown and the typed values are put back
     */
    public function page(Request $request, string $template, array $data = [], int $status = 200, ?Input $input = null, string $layout = 'layouts/public', ?string $timezone = null, array $wording = []): Response
    {
        $actor = $request->attributes['actor'] ?? null;
        if ($actor !== null && $layout === 'layouts/public') {
            $layout = 'layouts/app';
        }
        [, $path] = LocalePath::split($request->path);
        $route = $this->router()->match('GET', $path);
        $page = new Page(
            $request->attributes['locale'],
            $request->target(),
            $path,
            $route !== null && $route->localized,
            $this->session()->csrfToken(),
            $this->session()->takeNotice(),
            $input !== null && !$input->ok() ? $request->post : $this->session()->takeInput($request->path),
            $input === null ? [] : $input->errors,
            $timezone ?? $actor?->clinic['timezone'] ?? 'America/Toronto',
            $actor,
            $wording,
        );
        $status = $input !== null && !$input->ok() && $status === 200 ? 422 : $status;

        return Response::html($this->view()->render($page, $template, $data, $layout), $status);
    }

    /** Page E1 for an expected refusal, such as an address that does not exist. */
    public function errorPage(Request $request, int $status, string $key): Response
    {
        return $this->page($request, 'pages/error', ['message' => $key, 'reference' => ''], $status);
    }

    /** Page E1 when something broke. It uses no session and no database, since either may be the cause. */
    public function serverErrorPage(Request $request, string $reference): Response
    {
        return Response::html(self::plainError($this->view(), $request, 'err.server', $reference), 500);
    }

    /** Page E1 when the app cannot start at all. Nothing but the language files is needed. */
    public static function startupErrorPage(string $root, Request $request, string $reference): Response
    {
        $view = new View([$root . '/templates'], new Lang($root . '/lang'), new Router([]), '', false, self::VERSION, self::formatFor($root));

        return Response::html(self::plainError($view, $request, 'err.server', $reference), 503);
    }

    private static function plainError(View $view, Request $request, string $key, string $reference): string
    {
        [$french, $path] = LocalePath::split($request->path);
        $saved = $request->cookie(Lang::COOKIE);
        $locale = $request->attributes['locale'] ?? match (true) {
            $french => Lang::FR,
            in_array($saved, Lang::ALL, true) => $saved,
            default => Lang::fromBrowser($request->header('accept-language')) ?? Lang::EN,
        };

        return $view->render(new Page($locale, '/', $path, false), 'pages/error', ['message' => $key, 'reference' => $reference], 'layouts/plain');
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @param callable(): T $make
     * @return T
     */
    private function once(string $class, callable $make): object
    {
        return $this->made[$class] ??= $make();
    }
}
