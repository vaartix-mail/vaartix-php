<?php

declare(strict_types=1);

namespace Vaartix\Resources;

/** @internal */
final class Params
{
    /** snake_case keys PHP developers expect, mapped to the API's names. */
    private const NAMES = [
        'reply_to' => 'replyTo',
        'scheduled_at' => 'scheduledAt',
        'content_type' => 'contentType',
        'content_id' => 'contentId',
        'open_tracking' => 'openTracking',
        'click_tracking' => 'clickTracking',
    ];

    /**
     * @param array<array-key, mixed> $params
     * @return array<array-key, mixed>
     */
    public static function toApi(array $params): array
    {
        $out = [];
        foreach ($params as $key => $value) {
            $name = is_string($key) ? (self::NAMES[$key] ?? $key) : $key;
            $out[$name] = is_array($value) ? self::toApi($value) : $value;
        }
        return $out;
    }

    /** `since`/`until`: strings are sent as given, dates in UTC with `Z`. */
    public static function time(string|\DateTimeInterface|null $value): ?string
    {
        if (!$value instanceof \DateTimeInterface) {
            return $value;
        }
        $utc = \DateTimeImmutable::createFromInterface($value)->setTimezone(new \DateTimeZone('UTC'));
        return $utc->format((int) $utc->format('u') === 0 ? 'Y-m-d\\TH:i:s\\Z' : 'Y-m-d\\TH:i:s.v\\Z');
    }

    public static function id(string $id): string
    {
        return rawurlencode($id);
    }
}
