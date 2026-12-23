<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Input;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Services\Money;

/** Invoices, test payments and sample insurance claims. Demo mode only. */
final class BillingController extends Controller
{
    public function index(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'billing');
        $status = in_array($request->queryText('status'), ['open', 'paid', 'refunded'], true) ? $request->queryText('status') : null;
        $figures = $this->app->insights()->data($actor->clinic);

        return $this->page($request, 'app/billing', ['invoices' => $this->app->invoices()->all($actor->clinicId, $status), 'status' => $status ?? '', 'paid' => $figures['paid'], 'due' => $figures['due'], 'unpaid' => $figures['unpaid']]);
    }

    /** Makes the invoice for a visit, once. */
    public function create(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'billing');
        $visit = $this->found($this->app->appointments()->find($actor->clinicId, (int) $request->input('appointment')));
        if (!in_array($visit['status'], ['arrived', 'completed'], true)) {
            return $this->done('/app/appointments/' . $visit['id'], 'money.after_visit', kind: 'warning');
        }

        return $this->done('/app/billing/' . $this->app->money()->invoiceFor($actor->clinic, $visit), 'money.made');
    }

    public function show(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'billing');
        $invoice = $this->found($this->app->invoices()->find($actor->clinicId, $this->id($params)));

        return $this->page($request, 'my/invoice', ['invoice' => $invoice, 'payments' => $this->app->invoices()->payments($actor->clinicId, $invoice['id']), 'due' => $this->app->money()->due($invoice), 'pay' => '/app/billing/' . $invoice['id'], 'back' => '/app/billing', 'staff' => true, 'clinic' => $actor->clinic, 'insurers' => Money::INSURERS]);
    }

    public function act(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'billing');
        $invoice = $this->found($this->app->invoices()->find($actor->clinicId, $this->id($params)));
        $back = '/app/billing/' . $invoice['id'];
        $in = new Input($request);
        if ($request->input('action') === 'refund') {
            return $this->app->money()->refund($actor->clinicId, $invoice['id']) ? $this->done($back, 'money.refunded_now') : $this->done($back);
        }
        if ($request->input('action') === 'claim') {
            $insurer = $in->choice('insurer', Money::INSURERS);
            $answer = $in->ok() ? $this->app->money()->claim($actor->clinicId, $invoice['id'], $insurer) : null;

            return $answer === null ? $this->done($back) : $this->done($back, 'claim.now_' . $answer, kind: $answer === 'refused' ? 'warning' : 'success');
        }
        $card = $in->choice('card', Money::CARDS);
        $approved = $in->ok() && $this->app->money()->pay($actor->clinicId, $invoice['id'], $card);

        return $this->done($back, $approved ? 'money.paid_now' : 'money.declined_now', kind: $approved ? 'success' : 'error');
    }
}
