<?php

namespace App\Extensions;

use App\Support\AppVersion;

/**
 * Parsed theme.json / plugin.json.
 */
final readonly class Manifest
{
    /**
     * @param  array<string, mixed>  $data  raw manifest contents
     */
    public function __construct(
        public string $slug,
        public string $path,
        public string $name,
        public string $version,
        public ?string $description,
        public ?string $author,
        public array $data,
    ) {}

    public static function load(string $file): ?self
    {
        if (! is_file($file)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($file), true);

        if (! is_array($data) || empty($data['name'])) {
            return null;
        }

        $path = dirname($file);

        return new self(
            slug: basename($path),
            path: $path,
            name: $data['name'],
            version: $data['version'] ?? '0.0.0',
            description: $data['description'] ?? null,
            author: $data['author'] ?? null,
            data: $data,
        );
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->data, $key, $default);
    }

    /** Lowest OpenGallery version the extension works with ("requires_opengallery"), or null for any. */
    public function requiredVersion(): ?string
    {
        return self::requirement($this->get('requires_opengallery'));
    }

    /** Whether this site's OpenGallery version is new enough for the extension. */
    public function isCompatible(): bool
    {
        return self::supports($this->requiredVersion());
    }

    /** A manifest's "requires_opengallery" value as a version ("0.6" or "0.6.1"); anything else counts as none. */
    public static function requirement(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d+\.\d+(\.\d+)?$/', $value) === 1 ? $value : null;
    }

    /**
     * Whether $version (this site's by default) is at least $required. A
     * pre-release counts as its version (1.3.0-dev.4 as 1.3.0); development
     * copies without a release number (the repository's "0.2.0-dev", "dev")
     * meet every requirement, so extensions can be built against them.
     */
    public static function supports(?string $required, ?string $version = null): bool
    {
        $version ??= AppVersion::current();

        if ($required === null || ! AppVersion::isRelease($version) || preg_match('/-dev$/', $version) === 1) {
            return true;
        }

        return version_compare((string) preg_replace('/-.*$/', '', $version), $required, '>=');
    }

    /** The name to show, translated if theme.json / plugin.json gives a translation key. */
    public function label(): string
    {
        return self::text($this->name);
    }

    /** The description to show, translated like label(). */
    public function summary(): ?string
    {
        return $this->description === null ? null : self::text($this->description);
    }

    /**
     * A user-facing text from a manifest. A namespaced translation key
     * ("theme-default::settings.palette", "my-plugin::plugin.name") is looked
     * up in the extension's own language files; any other text is shown as
     * written, never matched against core's translations.
     */
    public static function text(mixed $text): mixed
    {
        return is_string($text) && preg_match('/^[\w.-]+::[\w.-]+$/', $text) === 1 ? __($text) : $text;
    }
}
