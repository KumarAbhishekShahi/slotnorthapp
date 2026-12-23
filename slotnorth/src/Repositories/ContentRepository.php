<?php

declare(strict_types=1);

namespace SlotNorth\Repositories;

use SlotNorth\Core\Db;

/** Platform pages, shared by every clinic. */
final class ContentRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    /** @return array<string, mixed>|null the newest published version, or a named one */
    public function published(string $slug, string $locale, ?string $version = null): ?array
    {
        return $this->db->row(
            'SELECT * FROM content_pages WHERE slug = :slug AND locale = :locale AND published_at IS NOT NULL'
            . ($version === null ? '' : ' AND version = :version') . ' ORDER BY published_at DESC, id DESC LIMIT 1',
            ['slug' => $slug, 'locale' => $locale] + ($version === null ? [] : ['version' => $version]),
        );
    }

    /** @return array<string, mixed>|null */
    public function find(string $slug, string $locale, string $version): ?array
    {
        return $this->db->row('SELECT * FROM content_pages WHERE slug = :slug AND locale = :locale AND version = :version', ['slug' => $slug, 'locale' => $locale, 'version' => $version]);
    }

    /** @return list<array<string, mixed>> */
    public function versions(string $slug): array
    {
        return $this->db->all('SELECT version, MAX(published_at) AS published_at, MAX(updated_at) AS updated_at, COUNT(*) AS languages FROM content_pages WHERE slug = :slug GROUP BY version ORDER BY MAX(id) DESC', ['slug' => $slug]);
    }

    /** @return list<string> */
    public function slugs(): array
    {
        return array_column($this->db->all('SELECT DISTINCT slug FROM content_pages ORDER BY slug'), 'slug');
    }

    /** @return list<array<string, mixed>> newest published version of each help article */
    public function help(string $locale): array
    {
        return $this->db->all(
            "SELECT c.slug, c.title, c.body_md FROM content_pages c WHERE c.slug LIKE 'help-%' AND c.locale = :locale AND c.published_at IS NOT NULL
                AND NOT EXISTS (SELECT 1 FROM content_pages n WHERE n.slug = c.slug AND n.locale = c.locale AND n.published_at IS NOT NULL
                    AND (n.published_at > c.published_at OR (n.published_at = c.published_at AND n.id > c.id))) ORDER BY c.title",
            ['locale' => $locale],
        );
    }

    /** Published versions are never changed. @return bool false when the version is already published */
    public function saveDraft(string $slug, string $locale, string $version, string $title, string $body, ?int $userId, string $now): bool
    {
        $current = $this->find($slug, $locale, $version);
        if ($current !== null && $current['published_at'] !== null) {
            return false;
        }
        if ($current === null) {
            $this->db->insert('content_pages', ['slug' => $slug, 'locale' => $locale, 'version' => $version, 'title' => $title, 'body_md' => $body, 'updated_by' => $userId, 'updated_at' => $now]);
        } else {
            $this->db->run('UPDATE content_pages SET title = :title, body_md = :body, updated_by = :user, updated_at = :now WHERE id = :id AND published_at IS NULL', ['title' => $title, 'body' => $body, 'user' => $userId, 'now' => $now, 'id' => $current['id']]);
        }

        return true;
    }

    public function publish(string $slug, string $version, string $now): void
    {
        $this->db->run('UPDATE content_pages SET published_at = :now WHERE slug = :slug AND version = :version AND published_at IS NULL', ['now' => $now, 'slug' => $slug, 'version' => $version]);
    }
}
