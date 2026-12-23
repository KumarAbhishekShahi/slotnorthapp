<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\Public;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\HttpException;
use SlotNorth\Core\Input;
use SlotNorth\Core\Markdown;
use SlotNorth\Core\Markup;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Services\Content;
use SlotNorth\Services\Support;

/** Pages P2 to P5. */
final class PagesController extends Controller
{
    public function pricing(Request $request, array $params): Response
    {
        $offers = [];
        foreach ($this->app->plans()['plans'] as $name => $plan) {
            $offers[] = ['@type' => 'Offer', 'name' => ucfirst($name), 'price' => number_format($plan['price_cents'] / 100, 2, '.', ''), 'priceCurrency' => 'CAD'];
        }

        return $this->page($request, 'public/pricing', [
            'title' => $this->t($request, 'seo.pricing.title'),
            'description' => $this->t($request, 'price.solo') . ' ' . $this->t($request, 'price.clinic'),
            'structured' => self::structured(['@type' => 'SoftwareApplication', 'name' => 'SlotNorth', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web', 'offers' => $offers]),
        ]);
    }

    /** @param array<string, mixed> $data facts for search engines, safe inside a script element */
    public static function structured(array $data): Markup
    {
        return new Markup(json_encode(['@context' => 'https://schema.org'] + $data, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES));
    }

    public function help(Request $request, array $params): Response
    {
        $search = $request->queryText('q');
        $articles = $this->app->content()->help($request->attributes['locale'], $search);
        $open = null;
        foreach ($articles as $article) {
            $open = $article['slug'] === $request->queryText('article') ? $article : $open;
        }

        return $this->page($request, 'public/help', [
            'title' => $open['title'] ?? $this->t($request, 'nav.help'),
            'search' => $search,
            'articles' => $articles,
            'open' => $open === null ? null : ['title' => $open['title'], 'body' => Markdown::html($open['body_md'])],
        ]);
    }

    public function legal(Request $request, array $params): Response
    {
        if (!in_array($params['page'], Content::LEGAL, true)) {
            throw HttpException::notFound();
        }
        $version = $request->queryText('version');
        $page = $this->found($this->app->content()->page($params['page'], $request->attributes['locale'], $version === '' ? null : $version));

        return $this->page($request, 'public/legal', [
            'title' => $page['title'],
            'version' => $page['version'],
            'date' => $page['published_at'],
            'headings' => Markdown::headings($page['body_md']),
            'body' => Markdown::html($page['body_md']),
            'older' => array_values(array_filter(array_column(array_filter($this->app->contentPages()->versions($params['page']), static fn (array $row) => $row['published_at'] !== null), 'version'), static fn (string $one) => $one !== $page['version'])),
        ]);
    }

    public function contact(Request $request, array $params): Response
    {
        return $this->page($request, 'public/contact', ['categories' => Support::CATEGORIES]);
    }

    public function sendContact(Request $request, array $params): Response
    {
        $in = new Input($request);
        $email = $in->email('email');
        $form = $this->app->support()->read($in);
        if (!$in->ok()) {
            return $this->page($request, 'public/contact', ['categories' => Support::CATEGORIES], $in);
        }
        if (!$this->app->limiter()->hit('contact', $request->ip, 5, 3600)) {
            throw new HttpException(429, 'contact.many');
        }
        $id = $this->app->support()->open(null, null, $email, $form, $request->attributes['locale']);

        return $this->page($request, 'public/contact_sent', ['number' => $id]);
    }

    /** Someone without an account reads our reply from a signed link. */
    public function reply(Request $request, array $params): Response
    {
        if (!$this->app->links()->verify('ticket', $params['id'], 1, $request->queryText('e'), $request->queryText('s'))) {
            throw HttpException::notFound();
        }
        $ticket = $this->found($this->app->tickets()->find((int) $params['id']));

        return $this->page($request, 'public/contact_reply', ['ticket' => $ticket, 'messages' => $this->app->tickets()->messages($ticket['id'])]);
    }

    /** For the monitoring service. Says "ok" or 503 and nothing else. */
    public function health(Request $request, array $params): Response
    {
        $response = new Response($this->app->health()->isHealthy() ? 200 : 503, '');
        $response->body = $response->status === 200 ? 'ok' : '';
        $response->headers['Content-Type'] = 'text/plain; charset=utf-8';

        return $response;
    }
}
