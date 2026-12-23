<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Input;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;

/** Messages between patients and the front desk, and the calls the assistant took. Demo mode only. */
final class InboxController extends Controller
{
    public function index(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'inbox');

        return $this->page($request, 'app/inbox', ['conversations' => $this->conversations($actor->clinicId), 'open' => null, 'messages' => []]);
    }

    public function show(Request $request, array $params): Response
    {
        return $this->conversation($request, $params);
    }

    public function send(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'inbox');
        $patient = $this->found($this->app->patients()->find($actor->clinicId, $this->id($params)));
        $in = new Input($request);
        $text = $in->text('message', 1000);
        if (!$in->ok()) {
            return $this->conversation($request, $params, $in);
        }
        $this->app->careNotes()->write($actor->clinicId, $patient['id'], 'staff', $actor->name, $text);

        return $this->done('/app/inbox/' . $patient['id'], 'my.sent');
    }

    public function calls(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'calls');

        return $this->page($request, 'app/calls', ['calls' => $this->app->care()->calls($actor->clinicId), 'open' => null, 'lines' => []]);
    }

    public function call(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'calls');
        $call = $this->found($this->app->care()->call($actor->clinicId, $this->id($params)));
        $this->audit($request, 'call.viewed', 'agent_call', $call['id']);
        $lines = json_decode((string) $this->app->crypto()->decrypt($call['transcript_enc']), true) ?? [];

        return $this->page($request, 'app/calls', ['calls' => $this->app->care()->calls($actor->clinicId), 'open' => array_diff_key($call, ['transcript_enc' => 1]), 'lines' => $lines]);
    }

    private function conversation(Request $request, array $params, ?Input $in = null): Response
    {
        $actor = $this->require($request, 'inbox');
        $patient = $this->found($this->app->patients()->find($actor->clinicId, $this->id($params)));
        $this->app->care()->markRead($actor->clinicId, $patient['id'], 'patient', $this->app->clock()->sql());

        return $this->page($request, 'app/inbox', [
            'conversations' => $this->conversations($actor->clinicId), 'open' => ['id' => $patient['id'], 'first_name' => $patient['first_name'], 'last_name' => $patient['last_name'], 'email' => $patient['email']],
            'messages' => $this->app->careNotes()->messages($actor->clinicId, $patient['id']),
        ], $in);
    }

    /** @return list<array<string, mixed>> */
    private function conversations(int $clinicId): array
    {
        return array_map(fn (array $row) => ['text' => mb_strimwidth((string) $this->app->crypto()->decrypt($row['body_enc']), 0, 60, '…')] + array_diff_key($row, ['body_enc' => 1]), $this->app->care()->conversations($clinicId));
    }
}
