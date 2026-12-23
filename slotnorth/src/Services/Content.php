<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use SlotNorth\Core\App;
use SlotNorth\Core\Lang;

final class Content
{
    public const LEGAL = ['privacy', 'terms', 'security', 'accessibility', 'agreement'];

    private bool $checked = false;

    public function __construct(private readonly App $app)
    {
    }

    /** The version that people accept now, stored with every consent. */
    public function version(string $slug): string
    {
        return $this->page($slug, Lang::EN)['version'];
    }

    /** @return array<string, mixed> */
    public function page(string $slug, string $locale, ?string $version = null): ?array
    {
        $this->ensureStarters();

        return $this->app->contentPages()->published($slug, $locale, $version);
    }

    /** @return list<array<string, mixed>> */
    public function help(string $locale, string $search = ''): array
    {
        $this->ensureStarters();
        $articles = $this->app->contentPages()->help($locale);
        if ($search === '') {
            return $articles;
        }
        $fold = static fn (string $text) => mb_strtolower((string) transliterator_transliterate('NFD; [:Nonspacing Mark:] Remove; NFC', $text));

        return array_values(array_filter($articles, static fn (array $article) => str_contains($fold($article['title'] . ' ' . $article['body_md']), $fold($search))));
    }

    /** Adds the starter pages to a new database. Existing pages are never touched. */
    public function ensureStarters(): void
    {
        if ($this->checked) {
            return;
        }
        $this->checked = true;
        $have = $this->app->contentPages()->slugs();
        $now = $this->app->clock()->sql();
        foreach (require $this->app->root . '/database/starter_content.php' as $slug => $texts) {
            if (in_array($slug, $have, true)) {
                continue;
            }
            foreach ($texts as $locale => [$title, $body]) {
                $this->app->contentPages()->saveDraft($slug, $locale, 'draft-1', $title, $body, null, $now);
            }
            $this->app->contentPages()->publish($slug, 'draft-1', $now);
        }
    }

    /**
     * Publishes both languages together and tells every owner when an agreement changes.
     *
     * @return string|null a language key when it cannot be published
     */
    public function publish(string $slug, string $version, int $adminId, string $ip): ?string
    {
        foreach ([Lang::FR => 'content.no_french', Lang::EN => 'content.no_english'] as $locale => $problem) {
            $page = $this->app->contentPages()->find($slug, $locale, $version);
            if ($page === null || trim($page['title']) === '' || trim($page['body_md']) === '') {
                return $problem;
            }
        }
        $this->app->db()->transaction(function () use ($slug, $version, $adminId, $ip): void {
            $now = $this->app->clock()->sql();
            $this->app->contentPages()->publish($slug, $version, $now);
            $this->app->audit()->write('platform_admin', 'content.published', null, $adminId, 'content_page', null, [preg_replace('/[^a-z0-9_]/', '_', $slug)], $ip);
            if (in_array($slug, ['agreement', 'privacy'], true)) {
                foreach ($this->app->db()->all("SELECT m.user_id, m.clinic_id, u.locale FROM memberships m JOIN users u ON u.id = m.user_id WHERE m.role = 'owner' AND m.status = 'active'") as $owner) {
                    $this->app->notifier()->toUser($owner['user_id'], 'terms_updated', $owner['locale'], "terms_updated:{$slug}:{$version}:{$owner['user_id']}", ['date_utc' => $now, 'link' => '/legal/' . $slug]);
                }
            }
        });

        return null;
    }
}
