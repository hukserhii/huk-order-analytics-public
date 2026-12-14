<?php
declare(strict_types=1);
namespace HUK\OrderAnalytics;

final class CampaignLabel
{
    public const FIELDS = ['campaign', 'content'];
    public const MAX_BYTES = 160;

    // null means missing, false means invalid or conflicting.
    public static function normalize(array $values, bool $dimension = false, bool $allowLongNumericId = false): string|false|null
    {
        if (!$values) { return null; }
        if (count($values) !== 1) { return false; }
        $value = reset($values);
        if (!is_string($value) || strlen($value) > self::MAX_BYTES) { return false; }
        if (in_array(strtolower(trim($value, ' ')), ['', '(none)', '(not set)'], true)) { return null; }
        if ($allowLongNumericId && preg_match('/\A[0-9]{16,}\z/', $value)) { return $value; }
        return self::valid($value, $dimension) ? $value : false;
    }

    public static function valid(string $value, bool $dimension = false): bool
    {
        if (strlen($value) > self::MAX_BYTES || trim($value, ' ') === '' || in_array($value, ['(none)', '⟦недоступна мітка⟧'], true)
            || preg_match('/[\p{C}\p{Zl}\p{Zp}<>@＠]/u', $value) !== 0) { return false; }
        $label = trim($value, ' ');
        $domain = $dimension && preg_match('/^[a-z0-9.-]+$/iD', $label) && AttributionClassifier::hostname('https://' . $label) !== null;
        if ($dimension && !$domain && (!preg_match('/^[\p{L}\p{M}\p{N}_-][\p{L}\p{M}\p{N} ._+-]*$/uD', $label)
            || str_contains($label, '..') || filter_var($label, FILTER_VALIDATE_IP))) { return false; }
        // Reject encoded octets, URLs, obvious telephone numbers and secret formats.
        return ($domain || !preg_match('~\bwww\.~i', $value))
            && !preg_match('~%[a-f0-9]{2}|[a-z][a-z0-9+.-]*://|\b(?:https?|ftp|file|mailto|tel|data|javascript):|^\s*/|\b[\w.-]+\.[a-z]{2,}[:/?#]|\b(?:[0-9]{1,3}\.){3}[0-9]{1,3}[:/?#]~i', $value)
            && !preg_match('~(?<![0-9])(?:[+()]?\d[().\p{Zs}-]*){7,}~u', $value)
            && !preg_match('~\b(?:(?:api[_ -]?key|access[_ -]?token|token|secret|pass(?:word|wd)?)\s*[:=]|bearer\s+|sk-(?:proj-)?[a-z0-9_-]{12,}|gh[pousr]_[a-z0-9]{12,}|github_pat_[a-z0-9_]{12,}|AKIA[A-Z0-9]{16}|eyJ[a-z0-9_-]{6,}\.[a-z0-9_-]{6,}\.[a-z0-9_-]{6,})~i', $value);
    }
}
