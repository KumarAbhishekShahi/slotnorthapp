<?php

declare(strict_types=1);

use SlotNorth\Controllers\Account\LoginController;
use SlotNorth\Controllers\Account\SignupController;
use SlotNorth\Controllers\Account\TokenController;
use SlotNorth\Controllers\App\AgreementController;
use SlotNorth\Controllers\App\AppointmentsController;
use SlotNorth\Controllers\App\AuditController;
use SlotNorth\Controllers\App\BillingController;
use SlotNorth\Controllers\App\CareController;
use SlotNorth\Controllers\App\ConnectionsController;
use SlotNorth\Controllers\App\FormsController;
use SlotNorth\Controllers\App\HoursController;
use SlotNorth\Controllers\App\InboxController;
use SlotNorth\Controllers\App\InsightsController;
use SlotNorth\Controllers\App\PatientsController;
use SlotNorth\Controllers\App\PlanController;
use SlotNorth\Controllers\App\PrivacyController;
use SlotNorth\Controllers\App\ProfileController;
use SlotNorth\Controllers\App\ReportsController;
use SlotNorth\Controllers\App\ResponsesController;
use SlotNorth\Controllers\App\ServicesController;
use SlotNorth\Controllers\App\SettingsController;
use SlotNorth\Controllers\App\SimulateController;
use SlotNorth\Controllers\App\SetupController;
use SlotNorth\Controllers\App\StaffWaitlistController;
use SlotNorth\Controllers\App\SupportController;
use SlotNorth\Controllers\App\TeamController;
use SlotNorth\Controllers\App\TodayController;
use SlotNorth\Controllers\Hooks\StripeController;
use SlotNorth\Controllers\Hooks\TwilioController;
use SlotNorth\Controllers\Ops\OpsController;
use SlotNorth\Controllers\Patient\BookingController;
use SlotNorth\Controllers\Patient\FormController;
use SlotNorth\Controllers\Patient\ManageController;
use SlotNorth\Controllers\Patient\PortalController;
use SlotNorth\Controllers\Patient\PreferencesController;
use SlotNorth\Controllers\Patient\WaitlistController;
use SlotNorth\Controllers\Public\AgentController;
use SlotNorth\Controllers\Public\ClinicController;
use SlotNorth\Controllers\Public\DemoController;
use SlotNorth\Controllers\Public\DirectoryController;
use SlotNorth\Controllers\Public\HomeController;
use SlotNorth\Controllers\Public\LanguageController;
use SlotNorth\Controllers\Public\PagesController;
use SlotNorth\Core\Route;
use SlotNorth\Security\Policy;

// The route table from section 8. Localized pages are written once and also answer under /fr.

$staff = ['owner', 'manager', 'reception', 'practitioner'];

return [
    new Route('GET', '/', [HomeController::class, 'show'], localized: true, index: true),
    new Route('POST', '/language', [LanguageController::class, 'change']),

    // F07, F08, F09
    new Route('GET', '/signup', [SignupController::class, 'show']),
    new Route('POST', '/signup', [SignupController::class, 'save']),
    new Route('GET', '/verify/{token}', [TokenController::class, 'verify'], linkPage: true),
    new Route('POST', '/verify/{token}', [TokenController::class, 'saveVerify'], linkPage: true),
    new Route('GET', '/login', [LoginController::class, 'show']),
    new Route('POST', '/login', [LoginController::class, 'password']),
    new Route('GET', '/login/code', [LoginController::class, 'askCode']),
    new Route('POST', '/login/code', [LoginController::class, 'code']),
    new Route('GET', '/login/setup', [LoginController::class, 'setup']),
    new Route('POST', '/login/setup', [LoginController::class, 'saveSetup']),
    new Route('POST', '/logout', [LoginController::class, 'logout']),
    new Route('GET', '/reset', [TokenController::class, 'askReset']),
    new Route('POST', '/reset', [TokenController::class, 'sendReset']),
    new Route('GET', '/reset/{token}', [TokenController::class, 'newPassword'], linkPage: true),
    new Route('POST', '/reset/{token}', [TokenController::class, 'savePassword'], linkPage: true),
    new Route('GET', '/invite/{token}', [TokenController::class, 'invite'], linkPage: true),
    new Route('POST', '/invite/{token}', [TokenController::class, 'acceptInvite'], linkPage: true),
    new Route('GET', '/app/team', [TeamController::class, 'show'], roles: Policy::roles('team')),
    new Route('POST', '/app/team', [TeamController::class, 'save'], roles: Policy::roles('team')),
    new Route('POST', '/app/team/{id}', [TeamController::class, 'change'], roles: Policy::roles('team')),
    new Route('GET', '/app/profile', [ProfileController::class, 'show'], roles: $staff),
    new Route('POST', '/app/profile', [ProfileController::class, 'save'], roles: $staff, whenReadOnly: true),
    new Route('POST', '/app/profile/signout-all', [ProfileController::class, 'signOutAll'], roles: $staff, whenReadOnly: true),

    // F01, F02, F03
    new Route('GET', '/c/{slug}', [ClinicController::class, 'show'], localized: true, index: true),
    new Route('GET', '/c/{slug}/times', [ClinicController::class, 'times'], localized: true),
    new Route('GET', '/c/{slug}/logo', [ClinicController::class, 'logo']),
    new Route('GET', '/c/{slug}/book', [BookingController::class, 'details'], localized: true),
    new Route('POST', '/c/{slug}/book', [BookingController::class, 'save'], localized: true),
    new Route('GET', '/booked/{id}.ics', [BookingController::class, 'calendar'], linkPage: true),
    new Route('GET', '/booked/{id}', [BookingController::class, 'booked'], linkPage: true),
    new Route('GET', '/m/{id}', [ManageController::class, 'show'], linkPage: true),
    new Route('POST', '/m/{id}/change', [ManageController::class, 'change'], linkPage: true),
    new Route('POST', '/m/{id}/cancel', [ManageController::class, 'cancel'], linkPage: true),

    // F07 steps 5 and 6, F10
    new Route('GET', '/app/setup', [SetupController::class, 'show'], roles: Policy::roles('settings')),
    new Route('POST', '/app/setup', [SetupController::class, 'save'], roles: Policy::roles('settings')),
    new Route('GET', '/app/settings', [SettingsController::class, 'show'], roles: Policy::roles('settings')),
    new Route('POST', '/app/settings', [SettingsController::class, 'save'], roles: Policy::roles('settings')),
    new Route('GET', '/app/services', [ServicesController::class, 'index'], roles: Policy::roles('services')),
    new Route('GET', '/app/services/{id}', [ServicesController::class, 'show'], roles: Policy::roles('services')),
    new Route('POST', '/app/services/{id}', [ServicesController::class, 'save'], roles: Policy::roles('services')),
    new Route('GET', '/app/hours', [HoursController::class, 'show'], roles: Policy::roles('hours')),
    new Route('POST', '/app/hours', [HoursController::class, 'save'], roles: Policy::roles('hours')),
    new Route('POST', '/app/hours/import', [HoursController::class, 'import'], roles: Policy::roles('hours')),

    // F11, F12
    new Route('GET', '/app', [TodayController::class, 'show'], roles: $staff),
    new Route('GET', '/app/appointments', [AppointmentsController::class, 'create'], roles: $staff),
    new Route('POST', '/app/appointments', [AppointmentsController::class, 'store'], roles: $staff),
    new Route('GET', '/app/appointments/{id}', [AppointmentsController::class, 'show'], roles: $staff),
    new Route('POST', '/app/appointments/{id}', [AppointmentsController::class, 'update'], roles: $staff),
    new Route('POST', '/app/appointments/{id}/move', [AppointmentsController::class, 'move'], roles: $staff),
    new Route('POST', '/app/appointments/{id}/cancel', [AppointmentsController::class, 'cancel'], roles: $staff),
    new Route('POST', '/app/appointments/{id}/resend', [AppointmentsController::class, 'resend'], roles: $staff),
    new Route('GET', '/app/patients', [PatientsController::class, 'index'], roles: $staff),
    new Route('GET', '/app/patients/{id}', [PatientsController::class, 'show'], roles: $staff),
    new Route('POST', '/app/patients/{id}', [PatientsController::class, 'save'], roles: $staff),
    new Route('POST', '/app/patients/{id}/merge', [PatientsController::class, 'merge'], roles: Policy::roles('merge')),

    // F06
    new Route('GET', '/prefs/{id}', [PreferencesController::class, 'show'], linkPage: true),
    new Route('POST', '/prefs/{id}', [PreferencesController::class, 'save'], linkPage: true),
    new Route('POST', '/hooks/twilio/status', [TwilioController::class, 'status'], csrf: false),
    new Route('POST', '/hooks/twilio/inbound', [TwilioController::class, 'inbound'], csrf: false),

    // F04, F13
    new Route('GET', '/f/{id}', [FormController::class, 'show'], linkPage: true),
    new Route('POST', '/f/{id}/unlock', [FormController::class, 'unlock'], linkPage: true),
    new Route('POST', '/f/{id}/step/{n}', [FormController::class, 'save'], linkPage: true),
    new Route('POST', '/f/{id}/submit', [FormController::class, 'submit'], linkPage: true),
    new Route('GET', '/app/forms', [FormsController::class, 'index'], roles: Policy::roles('templates')),
    new Route('POST', '/app/forms', [FormsController::class, 'create'], roles: Policy::roles('templates')),
    new Route('GET', '/app/forms/{id}', [FormsController::class, 'show'], roles: Policy::roles('templates')),
    new Route('POST', '/app/forms/{id}', [FormsController::class, 'save'], roles: Policy::roles('templates')),
    new Route('POST', '/app/forms/{id}/publish', [FormsController::class, 'publish'], roles: Policy::roles('templates')),
    new Route('GET', '/app/responses/{id}.pdf', [ResponsesController::class, 'pdf'], roles: Policy::roles('form_answers')),
    new Route('GET', '/app/responses/{id}', [ResponsesController::class, 'show'], roles: Policy::roles('form_answers')),
    new Route('POST', '/app/responses/{id}', [ResponsesController::class, 'review'], roles: Policy::roles('form_answers')),

    // F05
    new Route('GET', '/c/{slug}/waitlist', [WaitlistController::class, 'show'], localized: true),
    new Route('POST', '/c/{slug}/waitlist', [WaitlistController::class, 'join'], localized: true),
    new Route('GET', '/w/{id}/leave', [WaitlistController::class, 'askLeave'], linkPage: true),
    new Route('POST', '/w/{id}/leave', [WaitlistController::class, 'leave'], linkPage: true),
    new Route('GET', '/o/{id}', [WaitlistController::class, 'offer'], linkPage: true),
    new Route('POST', '/o/{id}/accept', [WaitlistController::class, 'accept'], linkPage: true),
    new Route('POST', '/o/{id}/decline', [WaitlistController::class, 'decline'], linkPage: true),
    new Route('GET', '/app/waitlist', [StaffWaitlistController::class, 'show'], roles: Policy::roles('waitlist')),
    new Route('POST', '/app/waitlist', [StaffWaitlistController::class, 'save'], roles: Policy::roles('waitlist')),

    // F14, F15, F16, F19
    new Route('GET', '/app/reports', [ReportsController::class, 'show'], roles: Policy::roles('reports')),
    new Route('GET', '/app/reports.csv', [ReportsController::class, 'csv'], roles: Policy::roles('reports')),
    new Route('GET', '/app/privacy', [PrivacyController::class, 'show'], roles: Policy::roles('privacy_log')),
    new Route('POST', '/app/privacy', [PrivacyController::class, 'save'], roles: Policy::roles('privacy_log'), whenReadOnly: true),
    new Route('POST', '/app/exports', [PrivacyController::class, 'export'], roles: Policy::roles('export_patient'), whenReadOnly: true),
    new Route('GET', '/app/exports/{id}', [PrivacyController::class, 'download'], roles: Policy::roles('export_patient')),
    new Route('POST', '/app/close-account', [PrivacyController::class, 'close'], roles: Policy::roles('export'), whenReadOnly: true),
    new Route('GET', '/app/audit', [AuditController::class, 'show'], roles: Policy::roles('audit')),
    new Route('GET', '/app/audit.csv', [AuditController::class, 'csv'], roles: Policy::roles('audit')),

    // F17, F18, F20, F21, F23 and public pages
    new Route('GET', '/pricing', [PagesController::class, 'pricing'], localized: true, index: true),
    new Route('GET', '/help', [PagesController::class, 'help'], localized: true, index: true),
    new Route('GET', '/legal/{page}', [PagesController::class, 'legal'], localized: true, index: true),
    new Route('GET', '/contact', [PagesController::class, 'contact'], localized: true, index: true),
    new Route('POST', '/contact', [PagesController::class, 'sendContact'], localized: true),
    new Route('GET', '/contact/{id}', [PagesController::class, 'reply'], linkPage: true),
    new Route('GET', '/health', [PagesController::class, 'health']),
    new Route('POST', '/hooks/stripe', [StripeController::class, 'event'], csrf: false),
    new Route('GET', '/app/agreement', [AgreementController::class, 'show'], roles: Policy::roles('agreement')),
    new Route('POST', '/app/agreement', [AgreementController::class, 'accept'], roles: Policy::roles('agreement'), whenReadOnly: true),
    new Route('GET', '/app/plan', [PlanController::class, 'show'], roles: Policy::roles('plan')),
    new Route('POST', '/app/plan/checkout', [PlanController::class, 'checkout'], roles: Policy::roles('plan'), whenReadOnly: true),
    new Route('POST', '/app/plan/portal', [PlanController::class, 'portal'], roles: Policy::roles('plan'), whenReadOnly: true),
    new Route('GET', '/app/support', [SupportController::class, 'index'], roles: $staff),
    new Route('POST', '/app/support', [SupportController::class, 'create'], roles: $staff, whenReadOnly: true),
    new Route('GET', '/app/support/{id}', [SupportController::class, 'show'], roles: $staff),
    new Route('POST', '/app/support/{id}', [SupportController::class, 'reply'], roles: $staff, whenReadOnly: true),
    new Route('GET', '/ops/clinics', [OpsController::class, 'clinics'], ops: true),
    new Route('GET', '/ops/clinics/{id}', [OpsController::class, 'clinic'], ops: true),
    new Route('POST', '/ops/clinics/{id}', [OpsController::class, 'saveClinic'], ops: true),
    new Route('GET', '/ops/support', [OpsController::class, 'support'], ops: true),
    new Route('GET', '/ops/support/{id}', [OpsController::class, 'ticket'], ops: true),
    new Route('POST', '/ops/support/{id}', [OpsController::class, 'replyTicket'], ops: true),
    new Route('GET', '/ops/content', [OpsController::class, 'content'], ops: true),
    new Route('POST', '/ops/content', [OpsController::class, 'saveContent'], ops: true),
    new Route('GET', '/ops/system', [OpsController::class, 'system'], ops: true),
    new Route('POST', '/ops/system', [OpsController::class, 'retry'], ops: true),

    // F22 and S01: only while app.env is demo
    new Route('GET', '/demo', [DemoController::class, 'show'], demoOnly: true),
    new Route('POST', '/demo/enter', [DemoController::class, 'enter'], demoOnly: true),
    new Route('GET', '/demo/outbox', [DemoController::class, 'outbox'], demoOnly: true),
    new Route('POST', '/app/responses/{id}/translate', [ResponsesController::class, 'translate'], roles: Policy::roles('form_answers'), demoOnly: true),

    // Release 2: demo-only features
    new Route('GET', '/clinics', [DirectoryController::class, 'show'], demoOnly: true),
    new Route('GET', '/call', [AgentController::class, 'call'], demoOnly: true),
    new Route('GET', '/chat', [AgentController::class, 'chat'], demoOnly: true),
    new Route('POST', '/call/start', [AgentController::class, 'start'], demoOnly: true),
    new Route('POST', '/call/say', [AgentController::class, 'say'], demoOnly: true),
    new Route('POST', '/call/end', [AgentController::class, 'end'], demoOnly: true),
    new Route('GET', '/my', [PortalController::class, 'home'], demoOnly: true),
    new Route('POST', '/my', [PortalController::class, 'send'], demoOnly: true),
    new Route('POST', '/my/exercises/{id}', [PortalController::class, 'exercise'], demoOnly: true),
    new Route('GET', '/my/invoices/{id}', [PortalController::class, 'invoice'], demoOnly: true),
    new Route('POST', '/my/invoices/{id}', [PortalController::class, 'pay'], demoOnly: true),
    new Route('GET', '/my/video/{id}', [PortalController::class, 'video'], demoOnly: true),
    new Route('POST', '/my/arrive/{id}', [PortalController::class, 'arrive'], demoOnly: true),
    new Route('POST', '/my/rate/{id}', [PortalController::class, 'rate'], demoOnly: true),
    new Route('GET', '/app/care/{id}', [CareController::class, 'show'], roles: Policy::roles('care'), demoOnly: true),
    new Route('POST', '/app/care/{id}', [CareController::class, 'save'], roles: Policy::roles('care'), demoOnly: true),
    new Route('GET', '/app/billing', [BillingController::class, 'index'], roles: Policy::roles('billing'), demoOnly: true),
    new Route('POST', '/app/billing', [BillingController::class, 'create'], roles: Policy::roles('billing'), demoOnly: true),
    new Route('GET', '/app/billing/{id}', [BillingController::class, 'show'], roles: Policy::roles('billing'), demoOnly: true),
    new Route('POST', '/app/billing/{id}', [BillingController::class, 'act'], roles: Policy::roles('billing'), demoOnly: true),
    new Route('GET', '/app/inbox', [InboxController::class, 'index'], roles: Policy::roles('inbox'), demoOnly: true),
    new Route('GET', '/app/inbox/{id}', [InboxController::class, 'show'], roles: Policy::roles('inbox'), demoOnly: true),
    new Route('POST', '/app/inbox/{id}', [InboxController::class, 'send'], roles: Policy::roles('inbox'), demoOnly: true),
    new Route('GET', '/app/calls', [InboxController::class, 'calls'], roles: Policy::roles('calls'), demoOnly: true),
    new Route('GET', '/app/calls/{id}', [InboxController::class, 'call'], roles: Policy::roles('calls'), demoOnly: true),
    new Route('POST', '/app/simulate', [SimulateController::class, 'run'], roles: Policy::roles('billing'), demoOnly: true),
    new Route('GET', '/app/insights', [InsightsController::class, 'show'], roles: Policy::roles('insights'), demoOnly: true),
    new Route('GET', '/app/connections', [ConnectionsController::class, 'show'], roles: Policy::roles('connections'), demoOnly: true),
    new Route('POST', '/app/connections', [ConnectionsController::class, 'save'], roles: Policy::roles('connections'), demoOnly: true),
    new Route('GET', '/app/locations', [ConnectionsController::class, 'locations'], roles: $staff, demoOnly: true),
    new Route('GET', '/app/phrases', [ConnectionsController::class, 'phrases'], roles: Policy::roles('phrases'), demoOnly: true),
    new Route('GET', '/app/video/{id}', [ConnectionsController::class, 'video'], roles: $staff, demoOnly: true),
    new Route('GET', '/feed/{id}', [ConnectionsController::class, 'feed'], linkPage: true, demoOnly: true),
];
