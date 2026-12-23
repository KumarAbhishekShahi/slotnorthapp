<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Input;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;

/** Page C18. People see their own requests; the owner sees all of the clinic's. */
final class SupportController extends Controller
{
    public function index(Request $request, array $params): Response
    {
        return $this->render($request);
    }

    public function create(Request $request, array $params): Response
    {
        $actor = $this->actor($request);
        $in = new Input($request);
        $form = $this->app->support()->read($in);
        if (!$in->ok()) {
            return $this->render($request, $in);
        }
        $this->limit($request, 'support', 20, 3600, (string) $actor->userId);
        $id = $this->app->support()->open($actor->clinicId, $actor->userId, $this->app->users()->find($actor->userId)['email'], $form, $request->attributes['locale']);
        $this->audit($request, 'ticket.created', 'support_ticket', $id);

        return $this->done('/app/support/' . $id, 'support.sent', ['number' => $id]);
    }

    public function show(Request $request, array $params): Response
    {
        $ticket = $this->ticket($request, $params);

        return $this->page($request, 'app/ticket', ['ticket' => $ticket, 'messages' => $this->app->tickets()->messages($ticket['id'])]);
    }

    /** Writing again opens a closed request. */
    public function reply(Request $request, array $params): Response
    {
        $ticket = $this->ticket($request, $params);
        $in = new Input($request);
        $message = $in->text('message', 5000);
        if (!$in->ok()) {
            return $this->page($request, 'app/ticket', ['ticket' => $ticket, 'messages' => $this->app->tickets()->messages($ticket['id'])], $in);
        }
        $this->app->db()->transaction(fn () => $this->app->tickets()->addMessage($ticket['id'], 'customer', $message, 'open', $this->app->clock()->sql()));

        return $this->done('/app/support/' . $ticket['id'], 'support.sent', ['number' => $ticket['id']]);
    }

    /** @return array<string, mixed> */
    private function ticket(Request $request, array $params): array
    {
        $actor = $this->actor($request);

        return $this->found($this->app->tickets()->find($this->id($params), $actor->clinicId, $actor->role === 'owner' ? null : $actor->userId));
    }

    private function render(Request $request, ?Input $in = null): Response
    {
        $actor = $this->actor($request);
        $search = $request->queryText('q');

        return $this->page($request, 'app/support', [
            'search' => $search,
            'articles' => $this->app->content()->help($request->attributes['locale'], $search),
            'tickets' => $this->app->tickets()->ofClinic($actor->clinicId, $actor->role === 'owner' ? null : $actor->userId),
            'categories' => \SlotNorth\Services\Support::CATEGORIES,
        ], $in);
    }
}
