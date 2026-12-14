<?php
declare(strict_types=1);
namespace HUK\OrderAnalytics;

final class AttributionClassifier
{
    public const KEYS = ['source_type', 'utm_source', 'utm_medium', 'referrer'];
    // Stable keys and legacy CSV labels. Localized labels are resolved only for display.
    public const SOURCES = [
        'instagram' => 'Instagram', 'facebook' => 'Facebook', 'tiktok' => 'TikTok',
        'google' => 'Google', 'bing' => 'Bing', 'telegram' => 'Telegram', 'youtube' => 'YouTube',
        'yahoo' => 'Yahoo', 'duckduckgo' => 'DuckDuckGo', 'brave_search' => 'Brave Search', 'ecosia' => 'Ecosia',
        'pinterest' => 'Pinterest', 'linkedin' => 'LinkedIn', 'x' => 'X', 'threads' => 'Threads',
        'whatsapp' => 'WhatsApp', 'viber' => 'Viber',
        'chatgpt' => 'ChatGPT', 'gemini' => 'Gemini', 'claude' => 'Claude', 'perplexity' => 'Perplexity',
        'copilot' => 'Microsoft Copilot', 'grok' => 'Grok', 'deepseek' => 'DeepSeek',
        'other_search' => 'Інші пошукові системи', 'other_social' => 'Інші соціальні мережі',
        'other_referral' => 'Інші реферальні джерела', 'direct' => 'Прямі переходи',
        'admin' => 'Адміністративна панель', 'unknown' => 'Невідоме джерело',
    ];
    public const AI_SOURCES = ['chatgpt', 'gemini', 'claude', 'perplexity', 'copilot', 'grok', 'deepseek'];
    public const CHANNELS = [
        'paid' => 'Рекламний', 'organic' => 'Органічний пошук', 'social' => 'Соціальні мережі',
        'referral' => 'Реферальний', 'email' => 'Електронна пошта', 'affiliate' => 'Партнерський',
        'direct' => 'Прямий', 'admin' => 'Адміністративний', 'unknown' => 'Невідомий канал',
    ];
    private const EXACT_DOMAINS = ['sitekit.withgoogle.com' => 'other_referral'];
    private const DOMAINS = [
        'instagram' => ['instagram.com'], 'facebook' => ['facebook.com', 'fb.me', 'fb.watch'],
        'tiktok' => ['tiktok.com'], 'google' => ['google.com', 'google.com.ua', 'google.co.uk', 'google.de', 'google.fr'],
        'bing' => ['bing.com'], 'telegram' => ['t.me', 'telegram.me', 'telegram.org'],
        'youtube' => ['youtube.com', 'youtu.be'],
        'yahoo' => ['yahoo.com'], 'duckduckgo' => ['duckduckgo.com'],
        'brave_search' => ['search.brave.com'], 'ecosia' => ['ecosia.org'],
        'pinterest' => ['pinterest.com', 'pin.it'], 'linkedin' => ['linkedin.com', 'lnkd.in'],
        'x' => ['twitter.com', 't.co', 'x.com'], 'threads' => ['threads.com', 'threads.net'],
        'whatsapp' => ['whatsapp.com', 'wa.me'], 'viber' => ['viber.com'],
        'chatgpt' => ['chatgpt.com', 'chat.openai.com'], 'gemini' => ['gemini.google.com'],
        'claude' => ['claude.ai'], 'perplexity' => ['perplexity.ai'],
        'copilot' => ['copilot.microsoft.com', 'copilot.com'], 'grok' => ['grok.com'],
        'deepseek' => ['deepseek.com'],
        'other_search' => ['aol.com', 'ask.com', 'about.com', 'globososo.com', 'go.mail.ru', 'rambler.ru', 'tut.by'],
        'other_social' => ['plus.google.com', 'plus.url.google.com'],
    ];
    private const TOKENS = [
        'instagram' => ['instagram', 'ig'], 'facebook' => ['facebook', 'fb'], 'tiktok' => ['tiktok', 'tik-tok'],
        'google' => ['google', 'com.google.android.googlequicksearchbox'], 'bing' => ['bing'], 'telegram' => ['telegram', 'tg'], 'youtube' => ['youtube'],
        'yahoo' => ['yahoo'], 'duckduckgo' => ['duckduckgo'], 'brave_search' => ['brave search'],
        'ecosia' => ['ecosia'], 'pinterest' => ['pinterest'], 'linkedin' => ['linkedin'], 'x' => ['twitter'],
        'threads' => ['threads'], 'whatsapp' => ['whatsapp'], 'viber' => ['viber'],
        'chatgpt' => ['chatgpt'], 'gemini' => ['gemini'], 'claude' => ['claude'], 'perplexity' => ['perplexity'],
        'copilot' => ['microsoft copilot'], 'grok' => ['grok'], 'deepseek' => ['deepseek'],
        'other_search' => ['aol', 'ask', 'about', 'globo', 'rambler'],
    ];

    public static function sourceLabels(): array
    {
        return array_replace(self::SOURCES, [
            'other_search' => __('Other search engines', 'huk-order-analytics'),
            'other_social' => __('Other social networks', 'huk-order-analytics'),
            'other_referral' => __('Other referral sources', 'huk-order-analytics'),
            'direct' => __('Direct traffic', 'huk-order-analytics'),
            'admin' => __('Admin dashboard', 'huk-order-analytics'),
            'unknown' => __('Unknown source', 'huk-order-analytics'),
        ]);
    }

    public static function channelLabels(): array
    {
        return array_replace(self::CHANNELS, [
            'paid' => __('Paid', 'huk-order-analytics'),
            'organic' => __('Organic search', 'huk-order-analytics'),
            'social' => __('Social networks', 'huk-order-analytics'),
            'referral' => __('Referral', 'huk-order-analytics'),
            'email' => __('Email', 'huk-order-analytics'),
            'affiliate' => __('Affiliate', 'huk-order-analytics'),
            'direct' => __('Direct', 'huk-order-analytics'),
            'admin' => __('Administrative', 'huk-order-analytics'),
            'unknown' => __('Unknown channel', 'huk-order-analytics'),
        ]);
    }

    public function __construct(private array $ownHosts = []) {}

    public function classify(array $metadata): array
    {
        $native = ['utm_source' => null, 'utm_medium' => null];
        $fields = []; $issues = []; $covered = false;
        foreach (self::KEYS as $key) {
            $values = $metadata[$key] ?? [];
            if (!is_array($values)) {
                $values = [$values];
            }
            if (array_key_exists($key, $native)) {
                $native[$key] = $this->nativeDimension($key, $values);
            }
            $clean = [];
            foreach ($values as $value) {
                if (!is_string($value) || strlen($value) > 4096 || preg_match('/[\x00-\x1F\x7F]/', $value)) {
                    $issues[] = 'invalid';
                    continue;
                }
                $value = strtolower(trim($value, " \n\r\t\v\0"));
                if ($value === '(none)' || ($value === '(direct)' && $key === 'utm_source')
                    || ($value === '(not set)' && array_key_exists($key, $native))) {
                    $value = '';
                }
                $covered = $covered || $value !== '';
                $clean[] = $value;
            }
            if (count($values) > 1) {
                $issues[] = count(array_unique($clean)) > 1 ? 'conflict' : 'duplicate';
            }
            $fields[$key] = $clean[0] ?? '';
        }
        $result = ['source' => 'unknown', 'channel' => 'unknown', 'covered' => $covered, 'issues' => array_values(array_unique($issues))] + $native;
        if ($issues) {
            return $result;
        }
        if (in_array(false, $native, true)) { $result['issues'][] = 'invalid'; }
        $type = $fields['source_type'];
        if (!in_array($type, ['', 'utm', 'organic', 'referral', 'admin', 'typein'], true)) {
            $result['issues'][] = 'unknown_type';
            return $result;
        }
        $source = is_string($native['utm_source']) ? $this->platform($fields['utm_source']) : null;
        $customSource = self::customKey($native['utm_source'], self::SOURCES);
        $host = self::hostname($fields['referrer']);
        $referrer = $host !== null && !$this->isOwnHost($host) ? $this->platform($host) : null;
        if ($type === 'admin') {
            $result['source'] = 'admin';
        } elseif ($type === 'typein') {
            $result['source'] = 'direct';
        } elseif ($type === 'utm' && ($source !== null || $customSource !== null)) {
            $result['source'] = $source ?? $customSource;
            if ($referrer !== null && $referrer !== $result['source']) {
                $result['issues'][] = 'utm_referrer_mismatch';
            }
        } elseif ($source !== null && $referrer !== null && $source !== $referrer) {
            $result['issues'][] = 'conflict';
            return $result;
        } elseif ($source !== null || $referrer !== null) {
            $result['source'] = $source ?? $referrer;
        } elseif ($type === 'organic' && is_string($native['utm_source'])) {
            $result['source'] = 'other_search';
        } elseif ($customSource !== null) {
            $result['source'] = $customSource;
        }
        if ($native['utm_medium'] !== false) {
            $result['channel'] = $this->channel($fields['utm_medium'], $type, $referrer !== null);
            if ($result['channel'] === 'unknown') {
                $result['channel'] = self::customKey($native['utm_medium'], self::CHANNELS) ?? 'unknown';
            }
        }
        return $result;
    }

    private function nativeDimension(string $field, array $values): string|false|null
    {
        $isSource = $field === 'utm_source';
        $raw = reset($values);
        if ($isSource && count($values) === 1 && is_string($raw)
            && strlen($raw) <= CampaignLabel::MAX_BYTES && strtolower(trim($raw, ' ')) === '(direct)') {
            return null;
        }
        $label = CampaignLabel::normalize($values, dimension: true);
        if (!is_string($label)) { return $label; }
        $value = strtolower(trim($label, ' '));
        $known = $isSource ? $this->platform($value) !== null : $this->channel($value, '', false) !== 'unknown';
        if ($known || self::customKey($label, $isSource ? self::SOURCES : self::CHANNELS) !== null) {
            return $label;
        }
        return false;
    }

    private static function customKey(string|false|null $raw, array $dictionary): ?string
    {
        if (!is_string($raw) || strlen($raw) > 64) { return null; }
        $slug = strtolower(trim($raw, ' '));
        $domain = preg_match('/^[a-z0-9.-]+$/D', $slug) && self::hostname('https://' . $slug) === $slug;
        if ((!$domain && !preg_match('/^[a-z][a-z0-9]*(?:[-_][a-z0-9]+)*$/D', $slug))
            || isset($dictionary[$slug]) || in_array($slug, ['none','null','undefined','not-set','not_set'], true)
            || preg_match('/(?:[0-9][_-]?){7}/', $slug)) { return null; }
        return 'utm:' . $slug;
    }

    public static function isCustomSourceKey(string $key): bool
    {
        return str_starts_with($key, 'utm:') && self::validFilter($key, self::SOURCES);
    }

    public static function validFilter(mixed $key, array $dictionary): bool
    {
        if (!is_string($key)) { return false; }
        if ($key === '' || isset($dictionary[$key])) { return true; }
        if (!str_starts_with($key, 'utm:')) { return false; }
        $value = substr($key, 4);
        return CampaignLabel::valid($value, dimension: true) && self::customKey($value, $dictionary) === $key;
    }

    public static function hostname(string $value): ?string
    {
        if ($value === '') { return null; }
        if (str_starts_with($value, '//')) { $value = 'https:' . $value; }
        if (!preg_match('~^https?://~i', $value) || preg_match('/[\x00-\x20\x7F\\\\]/', $value)) { return null; }
        try { $url = wp_parse_url($value); } catch (\ValueError $e) { return null; }
        if (!is_array($url) || isset($url['user']) || isset($url['pass']) || !isset($url['host'])) { return null; }
        if (str_ends_with($url['host'], '..')) { return null; }
        $host = strtolower(rtrim($url['host'], '.'));
        if (strlen($host) > 253 || !str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_IP)) { return null; }
        foreach (explode('.', $host) as $label) {
            if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $label)) { return null; }
        }
        if (isset($url['port']) && ($url['port'] < 1 || $url['port'] > 65535)) { return null; }
        return $host;
    }

    private function isOwnHost(string $host): bool
    {
        foreach ($this->ownHosts as $own) {
            $own = strtolower(rtrim((string) $own, '.'));
            if ($own !== '' && ($host === $own || str_ends_with($host, '.' . $own))) { return true; }
        }
        return false;
    }

    private function platform(string $value): ?string
    {
        if ($value === '') { return null; }
        foreach (self::TOKENS as $platform => $tokens) {
            if (in_array($value, $tokens, true)) { return $platform; }
        }
        if (!preg_match('/^[a-z0-9.-]+$/D', $value)) { return null; }
        $value = self::hostname('https://' . $value) ?? '';
        if ($value === '') { return null; }
        if (isset(self::EXACT_DOMAINS[$value])) { return self::EXACT_DOMAINS[$value]; }
        // Prefer the most specific domain: Google+ is not Google search.
        $best = null; $length = 0;
        foreach (self::DOMAINS as $platform => $domains) {
            foreach ($domains as $domain) {
                if (($value === $domain || str_ends_with($value, '.' . $domain)) && strlen($domain) > $length) {
                    $best = $platform; $length = strlen($domain);
                }
            }
        }
        // Only bare hostnames are accepted as source aliases, never URLs or paths.
        return preg_match('/^[a-z0-9.-]+$/D', $value) ? $best : null;
    }

    private function channel(string $medium, string $type, bool $externalKnown): string
    {
        foreach ([
            'paid' => ['cpc', 'ppc', 'paid', 'paid_social', 'paid-social', 'paid_search', 'display', 'banner'],
            'email' => ['email'], 'affiliate' => ['affiliate'], 'organic' => ['organic'],
            'social' => ['social', 'social-network', 'video'], 'referral' => ['referral'],
        ] as $channel => $tokens) {
            if (in_array($medium, $tokens, true)) { return $channel; }
        }
        if ($medium !== '' && $medium !== '(not set)') { return 'unknown'; }
        return match ($type) {
            'organic' => 'organic', 'typein' => 'direct', 'admin' => 'admin',
            'referral' => $externalKnown ? 'referral' : 'unknown', default => 'unknown',
        };
    }
}
