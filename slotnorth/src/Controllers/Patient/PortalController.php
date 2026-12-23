<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\Patient;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\HttpException;
use SlotNorth\Core\Input;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Services\Care;
use SlotNorth\Services\Money;

/** A patient's own account. Demo mode only: the visitor is a fictional patient of the seed. */
final class PortalController extends Controller
{
    /** @var array<string, mixed> */
    private array $clinic;
    /** @var array<string, mixed> */
    private array $patient;

    public function home(Request $request, array $params): Response
    {
        return $this->open() ?? $this->render($request);
    }

    public function send(Request $request, array $params): Response
    {
        if (($away = $this->open()) !== null) {
            return $away;
        }
        $in = new Input($request);
        $text = $in->text('message', 1000);
        if (!$in->ok()) {
            return $this->render($request, $in);
        }
        $this->limit($request, 'portal', 60, 3600);
        $this->app->careNotes()->write($this->clinic['id'], $this->patient['id'], 'patient', $this->patient['first_name'] . ' ' . $this->patient['last_name'], $text);

        return $this->done('/my#messages', 'my.sent');
    }

    public function exercise(Request $request, array $params): Response
    {
        if (($away = $this->open()) !== null) {
            return $away;
        }
        $this->app->careNotes()->toggleDay($this->clinic['id'], $this->patient['id'], $this->id($params), $this->app->availability()->today($this->clinic));

        return $this->done('/my#exercises');
    }

    public function invoice(Request $request, array $params): Response
    {
        if (($away = $this->open()) !== null) {
            return $away;
        }
        $invoice = $this->found($this->app->invoices()->find($this->clinic['id'], $this->id($params), $this->patient['id']));

        return $this->mine($request, 'invoice', ['invoice' => $invoice, 'payments' => $this->app->invoices()->payments($this->clinic['id'], $invoice['id']), 'due' => $this->app->money()->due($invoice), 'pay' => '/my/invoices/' . $invoice['id'], 'back' => '/my', 'staff' => false]);
    }

    public function pay(Request $request, array $params): Response
    {
        if (($away = $this->open()) !== null) {
            return $away;
        }
        $invoice = $this->found($this->app->invoices()->find($this->clinic['id'], $this->id($params), $this->patient['id']));
        $in = new Input($request);
        $card = $in->choice('card', Money::CARDS);
        $approved = $in->ok() && $this->app->money()->pay($this->clinic['id'], $invoice['id'], $card);

        return $this->done('/my/invoices/' . $invoice['id'], $approved ? 'money.paid_now' : 'money.declined_now', kind: $approved ? 'success' : 'error');
    }

    public function video(Request $request, array $params): Response
    {
        if (($away = $this->open()) !== null) {
            return $away;
        }
        $visit = $this->visit($this->id($params));
        $response = $this->mine($request, 'video', ['visit' => $visit, 'person' => $visit['practitioner_name'], 'back' => '/my']);
        $response->headers['Permissions-Policy'] = 'camera=(self), geolocation=(), microphone=(), payment=()';

        return $response;
    }

    /** "I am here", on the day of the visit. */
    public function arrive(Request $request, array $params): Response
    {
        if (($away = $this->open()) !== null) {
            return $away;
        }
        $visit = $this->visit($this->id($params));
        if (in_array('arrived', $this->app->booking()->allowedStatuses($this->clinic, $visit), true)) {
            $now = $this->app->clock()->sql();
            $this->app->db()->transaction(function () use ($visit, $now): void {
                $this->app->appointments()->update($this->clinic['id'], $visit['id'], ['status' => 'arrived', 'updated_at' => $now]);
                $this->app->appointments()->addEvent($visit['id'], 'status_changed', 'patient', null, $visit['status'], 'arrived', $now);
            });
        }

        return $this->done('/my', 'my.here_done');
    }

    public function rate(Request $request, array $params): Response
    {
        if (($away = $this->open()) !== null) {
            return $away;
        }
        $visit = $this->visit($this->id($params));
        $in = new Input($request);
        $stars = $in->int('stars', 1, 5);
        $comment = $in->text('comment', 400, false);
        if (!$in->ok() || $visit['status'] !== 'completed') {
            return $this->done('/my', 'my.no_stars', kind: 'error');
        }
        $this->app->care()->addFeedback($this->clinic['id'], $visit['id'], $stars, $comment === '' ? null : $this->app->crypto()->encrypt($comment), $this->app->clock()->sql());

        return $this->done('/my', 'my.rated');
    }

    /** @return array<string, mixed> */
    private function visit(int $id): array
    {
        $visit = $this->found($this->app->appointments()->find($this->clinic['id'], $id));
        if ($visit['patient_id'] !== $this->patient['id'] || $visit['status'] === 'cancelled') {
            throw HttpException::notFound();
        }

        return $visit;
    }

    /** @return Response|null where to go when nobody has entered as a patient */
    private function open(): ?Response
    {
        $clinic = $this->app->demo()->clinic();
        $id = $this->app->session()->get('demo_patient');
        $patient = $clinic === null || !is_int($id) ? null : $this->app->patients()->find($clinic['id'], $id);
        if ($patient === null) {
            return Response::redirect('/demo');
        }
        $this->clinic = $clinic;
        $this->patient = $patient;

        return null;
    }

    private function render(Request $request, ?Input $in = null): Response
    {
        $id = $this->clinic['id'];
        $now = $this->app->clock()->sql();
        $visits = $this->app->appointments()->ofPatient($id, $this->patient['id']);
        $rated = $this->app->care()->rated($id, $this->patient['id']);
        $next = array_reverse(array_values(array_filter($visits, static fn (array $one) => in_array($one['status'], ['booked', 'arrived'], true) && $one['ends_at'] > $now)));
        $past = array_slice(array_values(array_filter($visits, static fn (array $one) => $one['status'] === 'completed')), 0, 4);
        $links = [];
        foreach ($next as $one) {
            $links[$one['id']] = [
                'here' => in_array('arrived', $this->app->booking()->allowedStatuses($this->clinic, $one), true),
                'change' => '/m/' . $this->app->links()->make('manage', $one['public_id'], $one['link_version'], strtotime($one['ends_at'] . ' UTC')),
            ];
        }
        $today = $this->app->availability()->today($this->clinic);
        $response = $this->mine($request, 'home', [
            'next' => $next, 'links' => $links, 'past' => $past, 'rated' => $rated, 'today' => $today,
            'exercises' => array_map(static fn (array $row) => $row + ['picture' => Care::EXERCISES[$row['exercise']] ?? 'muscle', 'days' => array_filter(explode(',', $row['days_done']))], $this->app->care()->exercises($id, $this->patient['id'])),
            'scores' => $this->app->care()->scores($id, $this->patient['id']),
            'invoices' => $this->app->invoices()->ofPatient($id, $this->patient['id']),
            'messages' => $this->app->careNotes()->messages($id, $this->patient['id']),
        ], $in);
        $this->app->care()->markRead($id, $this->patient['id'], 'staff', $now);

        return $response;
    }

    /** @param array<string, mixed> $data */
    private function mine(Request $request, string $template, array $data, ?Input $in = null): Response
    {
        return $this->app->page($request, 'pages/my/' . $template, $data + ['clinic' => $this->clinic, 'me' => ['first_name' => $this->patient['first_name'], 'last_name' => $this->patient['last_name'], 'email' => $this->patient['email']]], 200, $in, 'layouts/my', $this->clinic['timezone']);
    }
}
