<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Cursor;

use Ogmdev\InfiniteListingBundle\Exception\InvalidCursorException;
use Ogmdev\InfiniteListingBundle\Listing\Direction;

/**
 * @internal
 */
final readonly class CursorCodec
{
    private const int SIGNATURE_BYTES = 16;
    private const string BINARY_KEY = 'b';

    private string $key;

    public function __construct(#[\SensitiveParameter] string $secret)
    {
        if ('' === $secret) {
            throw new \InvalidArgumentException('The cursor secret must not be empty.');
        }

        $this->key = hash_hmac('sha256', 'ogmdev/infinite-listing-bundle cursor', $secret, true);
    }

    public function encode(CursorPayload $payload): string
    {
        $json = json_encode([
            'l' => $payload->listing,
            's' => $payload->sort,
            'd' => $payload->direction->value,
            'c' => $payload->columns,
            'v' => array_map($this->encodeValue(...), $payload->values),
            'i' => $this->encodeValue($payload->id),
            'p' => $payload->position,
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION);

        return $this->base64UrlEncode($json).'.'.$this->base64UrlEncode($this->sign($json));
    }

    public function decode(string $cursor, string $listing, string $sort, Direction $direction): CursorPayload
    {
        $parts = explode('.', $cursor);
        if (2 !== \count($parts)) {
            throw InvalidCursorException::malformed();
        }

        $json = $this->base64UrlDecode($parts[0]);
        $signature = $this->base64UrlDecode($parts[1]);
        if (!hash_equals($this->sign($json), $signature)) {
            throw InvalidCursorException::forged();
        }

        try {
            $data = json_decode($json, true, 8, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw InvalidCursorException::malformed();
        }

        if (!\is_array($data)
            || !\is_string($data['l'] ?? null)
            || !\is_string($data['s'] ?? null)
            || !\is_string($data['d'] ?? null)
            || !\is_string($data['c'] ?? null)
            || !\is_array($data['v'] ?? null)
            || !array_is_list($data['v'])
            || !\array_key_exists('i', $data)
            || !\is_int($data['p'] ?? null)
        ) {
            throw InvalidCursorException::malformed();
        }

        if ($data['l'] !== $listing || $data['s'] !== $sort || $data['d'] !== $direction->value) {
            throw InvalidCursorException::boundToAnotherSort($listing, $sort, $direction->value);
        }

        $id = $this->decodeValue($data['i']);
        if (!\is_int($id) && !\is_string($id)) {
            throw InvalidCursorException::malformed();
        }

        return new CursorPayload($listing, $sort, $direction, $data['c'], array_map($this->decodeValue(...), $data['v']), $id, $data['p']);
    }

    private function sign(string $json): string
    {
        return substr(hash_hmac('sha256', $json, $this->key, true), 0, self::SIGNATURE_BYTES);
    }

    /**
     * @return int|float|string|bool|array{b: string}|null
     */
    private function encodeValue(int|float|string|bool|null $value): int|float|string|bool|array|null
    {
        if (\is_string($value) && !mb_check_encoding($value, 'UTF-8')) {
            return [self::BINARY_KEY => base64_encode($value)];
        }

        return $value;
    }

    private function decodeValue(mixed $value): int|float|string|bool|null
    {
        if (\is_array($value)) {
            $binary = \is_string($value[self::BINARY_KEY] ?? null) ? base64_decode($value[self::BINARY_KEY], true) : false;
            if (false === $binary || 1 !== \count($value)) {
                throw InvalidCursorException::malformed();
            }

            return $binary;
        }

        if (null !== $value && !\is_scalar($value)) {
            throw InvalidCursorException::malformed();
        }

        return $value;
    }

    private function base64UrlEncode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $encoded): string
    {
        if (1 !== preg_match('/^[A-Za-z0-9_-]*$/', $encoded)) {
            throw InvalidCursorException::malformed();
        }

        $decoded = base64_decode(strtr($encoded, '-_', '+/'), true);
        if (false === $decoded) {
            throw InvalidCursorException::malformed();
        }

        return $decoded;
    }
}
