<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\Account;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\HttpException;
use SlotNorth\Core\Input;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;

final class SignupController extends Controller
{
    public function show(Request $request, array $params): Response
    {
        if ($this->app->config->isDemo()) {
            return Response::redirect('/demo');
        }

        return $this->page($request, 'account/signup', ['provinces' => $this->provinces($request)]);
    }

    public function save(Request $request, array $params): Response
    {
        if ($this->app->config->isDemo()) {
            throw HttpException::notFound();
        }
        $this->limit($request, 'signup', 10, 3600);
        $country = $this->app->country();
        $in = new Input($request);
        $form = [
            'full_name' => $in->name('full_name', max: 120),
            'email' => $in->email('email'),
            'password' => $in->secret('password'),
            'clinic_name' => $in->text('clinic_name', 120, min: 2),
            'province' => $in->choice('province', $country['signup_provinces']),
            'postal_code' => $in->postal('postal_code', $country['postal_pattern']),
            'news' => $in->checked('news'),
        ];
        $problem = $this->app->accounts()->passwordProblem($form['password'], $form['email'], $form['full_name'], $form['clinic_name']);
        if ($problem !== null) {
            $in->fail('password', $problem);
        }
        if (!$in->checked('agree')) {
            $in->fail('agree', 'err.agree');
        }
        if (!$in->ok()) {
            return $this->page($request, 'account/signup', ['provinces' => $this->provinces($request)], $in);
        }
        $this->app->accounts()->register($form, $request->attributes['locale'], $request);

        return $this->page($request, 'account/check_email');
    }

    /** @return array<string, string> */
    private function provinces(Request $request): array
    {
        $country = $this->app->country();
        $list = [];
        foreach ($country['signup_provinces'] as $code) {
            $list[$code] = $country['provinces'][$code]['name'][$request->attributes['locale']];
        }

        return $list;
    }
}
