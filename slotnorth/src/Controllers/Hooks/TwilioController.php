<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\Hooks;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\HttpException;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Integrations\Sms\TwilioSender;
use SlotNorth\Services\Reminders;

/** Twilio's reports. The signature is checked before any field is used. */
final class TwilioController extends Controller
{
    private const STATUSES = ['delivered' => 'delivered', 'undelivered' => 'failed', 'failed' => 'failed'];

    public function status(Request $request, array $params): Response
    {
        $this->check($request);
        $status = self::STATUSES[$request->input('MessageStatus')] ?? null;
        $note = $this->app->notifications()->findByProvider($request->input('MessageSid'));
        if ($status !== null && $note !== null && $note['status'] !== 'delivered') {
            $code = preg_replace('/\D/', '', $request->input('ErrorCode'));
            $this->app->notifications()->update($note['id'], ['status' => $status, 'last_error' => $status === 'failed' ? 'twilio_' . substr((string) $code, 0, 10) : null]);
        }

        return $this->answer();
    }

    public function inbound(Request $request, array $params): Response
    {
        $this->check($request);
        if (Reminders::isStop($request->input('Body'))) {
            $this->app->reminders()->stopNumber($request->input('From'));
        }

        return $this->answer();
    }

    private function check(Request $request): void
    {
        if ($this->app->config->isDemo()) {
            throw HttpException::notFound();
        }
        $url = $this->app->config->string('app.url') . $request->target();
        if (!TwilioSender::validSignature($this->app->config->string('twilio.auth_token'), $url, $request->post, $request->header('x-twilio-signature'))) {
            throw new HttpException(403, 'err.404');
        }
    }

    private function answer(): Response
    {
        $response = new Response(200, '<?xml version="1.0" encoding="UTF-8"?><Response></Response>');
        $response->headers['Content-Type'] = 'text/xml; charset=utf-8';

        return $response;
    }
}
