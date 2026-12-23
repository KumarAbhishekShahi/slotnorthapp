<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\Public;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\HttpException;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;

/** The automated phone and chat assistant. Demo mode only. */
final class AgentController extends Controller
{
    public function call(Request $request, array $params): Response
    {
        $response = $this->show($request, 'phone');
        // The microphone is used only if the visitor presses "Talk" and the browser then says yes.
        $response->headers['Permissions-Policy'] = 'camera=(), geolocation=(), microphone=(self), payment=()';

        return $response;
    }

    public function chat(Request $request, array $params): Response
    {
        return $this->show($request, 'chat');
    }

    public function start(Request $request, array $params): Response
    {
        $clinic = $this->clinic();
        $channel = $request->input('channel') === 'chat' ? 'chat' : 'phone';
        $this->limit($request, 'agent', 300, 3600);
        $caller = null;
        foreach ($this->callers($clinic['id']) as $one) {
            $caller = $request->input('caller') === (string) $one['id'] ? $one['id'] : $caller;
        }
        $this->keep($this->app->agent()->start($clinic, $caller, $channel, $request->attributes['locale']));

        return $this->answer($request, 0);
    }

    public function say(Request $request, array $params): Response
    {
        $state = $this->state();
        if ($state === null) {
            return $this->done('/call');
        }
        $this->limit($request, 'agent', 300, 3600);
        $before = count($state['lines']);
        $this->keep($this->app->agent()->hear($this->clinic(), $state, $request->input('text'), $request->truncatedIp()));

        return $this->answer($request, $before);
    }

    public function end(Request $request, array $params): Response
    {
        $channel = $this->state()['channel'] ?? 'phone';
        $this->app->session()->remove('agent');

        return $this->done($channel === 'chat' ? '/chat' : '/call');
    }

    private function show(Request $request, string $channel): Response
    {
        $clinic = $this->clinic();
        $state = $this->state();

        return $this->page($request, 'demo/agent', [
            'title' => $this->t($request, $channel === 'chat' ? 'agent.chat_title' : 'agent.call_title'),
            'channel' => $channel,
            'clinic' => ['name' => $clinic['name'], 'phone' => $clinic['phone']],
            'callers' => $this->callers($clinic['id']),
            'talk' => $state !== null && $state['channel'] === $channel ? $state : null,
        ]);
    }

    private function answer(Request $request, int $from): Response
    {
        $state = $this->state();
        if (!str_contains($request->header('accept'), 'application/json')) {
            return $this->done(($state['channel'] === 'chat' ? '/chat' : '/call') . '#talk');
        }
        $response = new Response(200, json_encode([
            'lines' => array_slice($state['lines'], min($from, count($state['lines']) - 1)), 'choices' => array_column($state['choices'], 'text'), 'ended' => $state['ended'], 'outcome' => $state['outcome'],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $response->headers['Content-Type'] = 'application/json; charset=utf-8';

        return $response;
    }

    /** Only the fictional patients of the seed can be chosen, never someone that a visitor typed in. @return list<array<string, mixed>> */
    private function callers(int $clinicId): array
    {
        return $this->app->db()->all("SELECT id, first_name, last_name, email FROM patients WHERE clinic_id = :clinic AND email LIKE '%@example.com' ORDER BY id LIMIT 6", ['clinic' => $clinicId]);
    }

    /** @return array<string, mixed> */
    private function clinic(): array
    {
        return $this->app->demo()->clinic() ?? throw HttpException::notFound();
    }

    /** What was said is encrypted in the session, like every half-finished form. */
    private function keep(array $state): void
    {
        $this->app->session()->set('agent', base64_encode($this->app->crypto()->encrypt(json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))));
    }

    /** @return array<string, mixed>|null */
    private function state(): ?array
    {
        $kept = $this->app->session()->get('agent');
        $state = is_string($kept) ? json_decode((string) $this->app->crypto()->decrypt((string) base64_decode($kept, true)), true) : null;

        // After the nightly reset the call is gone.
        return is_array($state) && $this->app->care()->call($this->clinic()['id'], $state['call']) !== null ? $state : null;
    }
}
