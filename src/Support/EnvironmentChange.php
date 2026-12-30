<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

/**
 * What a write to the environment in Envoyer would do: key names only, never a
 * value.
 */
final class EnvironmentChange
{
    /**
     * @param  list<string>  $added
     * @param  list<string>  $changed
     * @param  list<string>  $removed
     * @param  list<string>  $warnings
     */
    public function __construct(
        public readonly array $added = [],
        public readonly array $changed = [],
        public readonly array $removed = [],
        public readonly array $warnings = [],
    ) {}

    public static function fromPreview(array $preview): self
    {
        return new self(
            added: self::strings($preview['added'] ?? []),
            changed: self::strings($preview['changed'] ?? []),
            removed: self::strings($preview['removed'] ?? []),
            warnings: self::strings($preview['warnings'] ?? []),
        );
    }

    public function isEmpty(): bool
    {
        return $this->added === [] && $this->changed === [] && $this->removed === [];
    }

    /**
     * Another APP_KEY logs everyone out and makes encrypted data unreadable, and
     * a removed key can break the site, so only a person may approve those.
     */
    public function needsPerson(): bool
    {
        return $this->removed !== [] || in_array('APP_KEY', $this->changed, true);
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $values): array
    {
        return array_values(array_filter((array) $values, is_string(...)));
    }
}
