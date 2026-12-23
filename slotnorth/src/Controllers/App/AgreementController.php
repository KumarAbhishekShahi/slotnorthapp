<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Markdown;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;

/** Asks an owner to accept a new version of the clinic agreement or privacy page. */
final class AgreementController extends Controller
{
    public function show(Request $request, array $params): Response
    {
        $this->require($request, 'agreement');
        $pages = [];
        foreach (['agreement', 'privacy'] as $slug) {
            $page = $this->app->content()->page($slug, $request->attributes['locale']);
            $pages[] = ['title' => $page['title'], 'version' => $page['version'], 'body' => Markdown::html($page['body_md'])];
        }

        return $this->page($request, 'app/agreement', ['pages' => $pages]);
    }

    public function accept(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'agreement');
        $this->app->db()->transaction(function () use ($request, $actor): void {
            $now = $this->app->clock()->sql();
            $locale = $request->attributes['locale'];
            $version = $this->app->content()->version('agreement');
            $this->app->clinics()->update($actor->clinicId, ['agreement_version' => $version, 'agreement_accepted_at' => $now], $now);
            $this->app->consents()->forUser($actor->clinicId, $actor->userId, 'clinic_agreement', true, $version, $locale, $request->truncatedIp(), $now);
            $this->app->consents()->forUser($actor->clinicId, $actor->userId, 'privacy_notice', true, $this->app->content()->version('privacy'), $locale, $request->truncatedIp(), $now);
            $this->audit($request, 'agreement.accepted', 'clinic', $actor->clinicId);
        });

        return $this->done('/app', 'state.saved');
    }
}
