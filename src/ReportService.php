<?php
declare(strict_types=1);
namespace HUK\OrderAnalytics;

final class ReportService
{
    private int $started;
    private int $baselineUsedMemory;
    private ResourcePolicy $budget;

    public function __construct(
        private OrderReader $reader,
        private AttributionClassifier $classifier,
        private ?ReportDiagnostics $diagnostics = null,
        private ?ResourcePolicy $policy = null,
        private ?int $requestStarted = null
    ) {}

    private function guard(int $reserveBytes = 0): void
    {
        if (!$this->budget->canReserve(memory_get_usage(true), $reserveBytes)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
            throw new ReportException(__('Insufficient PHP memory headroom. Shorten the date range or select fewer statuses.', 'huk-order-analytics'), ReportException::MEMORY_HEADROOM);
        }
        if (memory_get_usage(false) - $this->baselineUsedMemory > $this->budget->growthLimitBytes) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
            throw new ReportException(__('The report exceeded its memory budget. Shorten the date range or select fewer statuses.', 'huk-order-analytics'), ReportException::MEMORY_BUDGET);
        }
        $start = $this->requestStarted ?? $this->started;
        if (hrtime(true) - $start >= $this->budget->wallTimeSeconds * 1000000000) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
            throw new ReportException(__('The report exceeded its time limit. Shorten the date range or select fewer statuses.', 'huk-order-analytics'), ReportException::TIME_LIMIT);
        }
    }

    public function build(array $filters): array
    {
        $this->started = hrtime(true);
        $this->budget = $this->policy ?? ResourcePolicy::current();
        $this->baselineUsedMemory = memory_get_usage(false);
        $diagnostics = $this->diagnostics;
        if ($diagnostics) {
            $diagnostics->buildBaseline = ReportDiagnostics::memory();
            $diagnostics->stage = 'ids';
            $diagnostics->resourcePolicy = $this->budget;
            $started = hrtime(true);
        }
        $this->guard();
        $ids = $this->reader->ids($filters, $this->budget->candidateLimit + 1);
        if ($diagnostics) {
            $diagnostics->idsMs = ReportDiagnostics::elapsed($started);
            $diagnostics->candidates = count($ids);
        }
        $this->guard();
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
        if (count($ids) > $this->budget->candidateLimit) { throw new ReportException(__('Too many orders match the initial query. Shorten the date range or select fewer statuses.', 'huk-order-analytics'), ReportException::ORDER_LIMIT); }
        foreach ($ids as $id) {
            if (!is_int($id) || $id < 1) { throw ReportException::readFailure(); }
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
        if (count($ids) !== count(array_unique($ids))) { throw new ReportException(__('The order ID selection was inconsistent. Generate the report again.', 'huk-order-analytics')); }
        $deviceCounts = array_fill_keys(array_keys(DeviceType::LABELS), 0);
        $deviceFilter = $filters['device'] ?? '';
        $rows = []; $groups = []; $currencies = []; $covered = 0; $unknown = 0; $quality = 0;
        $utmGroups = ['campaign' => [], 'content' => []];
        $utmOptions = ['campaign' => [], 'content' => []];
        $customOptions = ['source' => [], 'channel' => []];
        $campaignFilter = $filters['campaign'] ?? '';
        $contentFilter = $filters['content'] ?? '';
        $precision = $this->reader->precision();
        foreach (array_chunk($ids, ResourcePolicy::BATCH_SIZE) as $index => $chunk) {
            $this->guard();
            if ($diagnostics) {
                $diagnostics->stage = 'batch_read';
                $batchStart = hrtime(true);
                $diagnostics->batches[$index] = ['size' => count($chunk), 'read_ms' => null, 'total_ms' => null];
            }
            try {
                $records = $this->reader->records($chunk);
                if ($diagnostics) {
                    $diagnostics->batches[$index]['read_ms'] = ReportDiagnostics::elapsed($batchStart);
                    $diagnostics->batches[$index]['after_read_memory'] = ReportDiagnostics::memory();
                    $diagnostics->stage = 'batch_process';
                }
                $this->guard();
                $seen = [];
                foreach ($records as $record) {
                    $this->guard();
                    if (!is_array($record) || !isset($record['id'], $record['status'], $record['created'], $record['meta'])
                        || !is_int($record['created']) || !is_array($record['meta'])) {
                        throw ReportException::readFailure();
                    }
                    $id = $record['id'];
                    if (!in_array($id, $chunk, true) || isset($seen[$id])) { throw new ReportException(__('The order selection was inconsistent. Generate the report again.', 'huk-order-analytics')); }
                    $seen[$id] = true;
                    if ($record['created'] < $filters['start'] || $record['created'] > $filters['end'] || !in_array($record['status'], $filters['statuses'], true)) {
                        throw new ReportException(__('Orders changed during the query. Generate the report again.', 'huk-order-analytics'));
                    }
                    if ($diagnostics) { $started = hrtime(true); }
                    $attribution = $this->classifier->classify($record['meta']);
                    if ($diagnostics) {
                        ++$diagnostics->processed;
                        $diagnostics->classificationMs += ReportDiagnostics::elapsed($started);
                    }
                    $device = $record['device'] ?? 'unknown';
                    if (!isset(DeviceType::LABELS[$device])) { $device = 'unknown'; }
                    if ($deviceFilter !== '' && $device !== $deviceFilter) { continue; }
                    foreach (['source', 'channel'] as $dimension) {
                        $key = $attribution[$dimension];
                        if (!str_starts_with($key, 'utm:')) { continue; }
                        $customOptions[$dimension][$key] = true;
                        if (count($customOptions[$dimension]) > ResourcePolicy::CUSTOM_VALUE_LIMIT) {
                            throw new ReportException(__('Too many distinct UTM sources or channels. Shorten the date range or select fewer statuses.', 'huk-order-analytics'), ReportException::RESPONSE_LIMIT);
                        }
                    }
                    if (($filters['source'] !== '' && $attribution['source'] !== $filters['source']) || ($filters['channel'] !== '' && $attribution['channel'] !== $filters['channel'])) { continue; }
                    if ($diagnostics) { $started = hrtime(true); }
                    $campaign = array_key_exists('campaign', $record) ? $record['campaign'] : null;
                    $content = array_key_exists('content', $record) ? $record['content'] : null;
                    // Collect options before either UTM filter so neither list depends on the other.
                    if (is_string($campaign)) { $utmOptions['campaign'][':' . $campaign] = $campaign; }
                    if (is_string($content)) { $utmOptions['content'][':' . $content] = $content; }
                    if (($campaignFilter !== '' && $campaign !== $campaignFilter) || ($contentFilter !== '' && $content !== $contentFilter)) { continue; }
                    if (!isset($record['date'], $record['edit_url']) || !is_string($record['date']) || !is_string($record['edit_url'])) {
                        throw ReportException::readFailure();
                    }
                    $total = Decimal::parse($record['total'] ?? null); $refund = Decimal::parse($record['refunded'] ?? null);
                    if ($total < 0 || $refund < 0 || !is_string($record['currency'] ?? null) || $record['currency'] === '' || !$this->reader->validCurrency($record['currency'])) { throw new ReportException(__('Financial data could not be determined. The report was not generated.', 'huk-order-analytics')); }
                    $net = Decimal::add($total, -$refund);
                    $currency = $record['currency']; $source = $attribution['source'];
                    ++$deviceCounts[$device];
                    $covered += (int) $attribution['covered']; $unknown += (int) ($source === 'unknown');
                    $quality += (int) (!empty($attribution['issues']) || $net < 0 || $campaign === false || $content === false
                        || ($record['utm_term'] ?? null) === false || ($record['utm_id'] ?? null) === false);
                    $currencies[$currency] ??= ['count' => 0, 'units' => 0];
                    ++$currencies[$currency]['count']; $currencies[$currency]['units'] = Decimal::add($currencies[$currency]['units'], $net);
                    $channel = $attribution['channel'];
                    $campaignGroup = ['source' => $source, 'channel' => $channel, 'campaign' => $campaign];
                    $contentGroup = $campaignGroup + ['content' => $content];
                    $this->addGroup($groups[$source], ['source' => $source], $currency, $net);
                    // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Collision-free internal key from validated scalar fields only; no deserialization or untrusted objects.
                    $this->addGroup($utmGroups['campaign'][serialize($campaignGroup)], $campaignGroup, $currency, $net);
                    // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Collision-free internal key from validated scalar fields only; no deserialization or untrusted objects.
                    $this->addGroup($utmGroups['content'][serialize($contentGroup)], $contentGroup, $currency, $net);
                    $rows[] = ['id' => (string) $id, 'created' => $record['created'], 'date' => $record['date'], 'date_iso' => $record['date_iso'] ?? null, 'device' => $device, 'status' => $record['status'],
                        'source' => $source, 'channel' => $channel, 'campaign' => $campaign, 'content' => $content, 'currency' => $currency,
                        'utm_source' => $attribution['utm_source'], 'utm_medium' => $attribution['utm_medium'],
                        'utm_term' => $record['utm_term'] ?? null, 'utm_id' => $record['utm_id'] ?? null,
                        'amount' => Decimal::format($net, $precision), 'units' => (string) $net, 'edit_url' => $record['edit_url']];
                    if ($diagnostics) { $diagnostics->aggregationMs += ReportDiagnostics::elapsed($started); }
                }
                if (count($seen) !== count($chunk)) { throw new ReportException(__('Some orders could not be read. Generate the report again.', 'huk-order-analytics')); }
                unset($records); $this->guard();
            } finally {
                if ($diagnostics) {
                    $diagnostics->batches[$index]['total_ms'] = ReportDiagnostics::elapsed($batchStart);
                    $diagnostics->batches[$index]['after_processing_memory'] = ReportDiagnostics::memory();
                }
            }
        }
        if ($diagnostics) {
            $diagnostics->stage = 'finalize';
            $started = hrtime(true);
        }
        foreach ($currencies as &$data) { $data = $this->financial($data, $precision); } unset($data);
        $count = count($rows);
        $this->finishGroups($groups, $count, $precision);
        foreach (CampaignLabel::FIELDS as $field) {
            $this->finishGroups($utmGroups[$field], $count, $precision);
        }
        if ($diagnostics) {
            $diagnostics->aggregationMs += ReportDiagnostics::elapsed($started);
            $started = hrtime(true);
        }
        $this->guard();
        usort($rows, static fn(array $a, array $b): int => ($b['created'] <=> $a['created']) ?: ($b['id'] <=> $a['id']));
        if ($diagnostics) { $diagnostics->sortMs = ReportDiagnostics::elapsed($started); }
        $devices = [];
        foreach ($deviceCounts as $device => $deviceCount) {
            $devices[] = ['device' => $device, 'count' => $deviceCount, 'share' => $count ? round($deviceCount / $count * 100, 2) : null];
        }
        $report = ['period' => $filters['period'] ?? null, 'devices' => $devices, 'count' => $count, 'coverage' => $count ? round($covered / $count * 100, 2) : null,
            'unknown' => $count ? round($unknown / $count * 100, 2) : null, 'quality' => $quality,
            'currencies' => $currencies, 'groups' => array_values($groups), 'rows' => $rows,
            'utm_groups' => $utmGroups, 'utm_options' => array_map('array_values', $utmOptions),
            'custom_options' => array_map('array_keys', $customOptions),
            'generated' => $this->reader->generated(), 'elapsed_ms' => round(ReportDiagnostics::elapsed($this->started), 1)];
        $this->guard($this->budget->projectionLimitBytes + 1048576);
        if ($diagnostics) {
            $diagnostics->stage = 'json_preflight';
            $started = hrtime(true);
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Strict projection validation and byte budgeting must reject invalid UTF-8; wp_json_encode recovery would alter fail-closed behavior.
        $json = json_encode($report, JSON_UNESCAPED_UNICODE);
        if ($diagnostics) {
            $diagnostics->jsonMs = ReportDiagnostics::elapsed($started);
            $diagnostics->responseBytes = $json === false ? null : strlen($json);
        }
        if ($json === false) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
            throw new ReportException(__('The server could not prepare a valid response.', 'huk-order-analytics'), ReportException::INVALID_RESPONSE);
        }
        if (strlen($json) > $this->budget->projectionLimitBytes) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception data and numeric reason codes; JSON response is encoded and rendered using textContent, not HTML.
            throw new ReportException(__('The report is too large. Shorten the date range or select fewer statuses.', 'huk-order-analytics'), ReportException::RESPONSE_LIMIT);
        }
        $bytes = strlen($json);
        unset($json);
        // Allow for encoding and buffering the final AJAX envelope.
        $this->guard(2 * $bytes + 1048576);
        if ($diagnostics) { $diagnostics->stage = 'complete'; }
        return $report;
    }
    private function addGroup(?array &$group, array $labels, string $currency, int $net): void
    {
        $group ??= $labels + ['count' => 0, 'currencies' => []];
        ++$group['count'];
        $data = &$group['currencies'][$currency];
        $data ??= ['count' => 0, 'units' => 0];
        ++$data['count'];
        $data['units'] = Decimal::add($data['units'], $net);
    }
    private function finishGroups(array &$groups, int $count, int $precision): void
    {
        $groups = array_values($groups);
        foreach ($groups as &$group) {
            $this->guard();
            $group['share'] = round($group['count'] / $count * 100, 2);
            foreach ($group['currencies'] as &$data) { $data = $this->financial($data, $precision); }
            unset($data);
        }
    }
    private function financial(array $data, int $precision): array
    {
        return ['count' => $data['count'], 'total' => Decimal::format($data['units'], $precision),
            'average' => Decimal::format($data['units'], $precision, $data['count'])];
    }
}
