<?php

namespace App\Services\Upload;

use App\Enums\UploadBatchStatus;
use App\Enums\UploadRowStatus;
use App\Exceptions\BusinessRuleException;
use App\Jobs\ParseUploadBatch;
use App\Models\Customer;
use App\Models\Product;
use App\Models\UploadBatch;
use App\Models\UploadRow;
use App\Services\Ai\AiJsonClient;
use App\Services\Ai\AiUnavailableException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * AI help for upload rows with an unknown customer or item code: the AI picks the most likely
 * existing customer/product, a person accepts it, and the file is checked again with the fix.
 */
class FixSuggestionService
{
    public const UNKNOWN_CUSTOMER = 'Unknown customer — add customer first.';

    public const UNKNOWN_ITEM = 'Unknown item.';

    /** Kind => the upload field it corrects. */
    public const FIELDS = ['customer' => 'customer_code', 'item' => 'item_code'];

    /** At most this many unknown codes are sent in one request. */
    private const MAX_PROBLEMS = 40;

    /** Closest existing records offered to the AI for each unknown code. */
    private const CANDIDATES = 15;

    public function __construct(private readonly AiJsonClient $ai) {}

    public function enabled(): bool
    {
        return $this->ai->isAvailable();
    }

    /**
     * @return list<array{kind: string, from: string, to: string, to_name: string, rows: int, confidence: string, reason: string}>
     */
    public function suggest(UploadBatch $batch): array
    {
        if (! $this->enabled()) {
            throw new BusinessRuleException('The AI helper is not set up yet. Ask your administrator to add the AI key.', 'AI_NOT_SET_UP');
        }

        $problems = $this->problems($batch);
        if ($problems === []) {
            return [];
        }

        $cacheKey = 'upload-ai-fixes:'.$batch->id.':'.md5((string) json_encode($problems));

        return Cache::remember($cacheKey, now()->addDay(), fn () => $this->askAi($problems));
    }

    /**
     * Record an accepted fix and check the file again with it.
     */
    public function apply(UploadBatch $batch, string $kind, string $from, string $to): UploadBatch
    {
        if ($batch->status !== UploadBatchStatus::VALIDATED) {
            throw new BusinessRuleException('This upload can no longer be changed.', 'BATCH_NOT_EDITABLE');
        }

        $exists = $kind === 'customer'
            ? Customer::query()->where('customer_code', $to)->exists()
            : Product::query()->where('item_code', $to)->exists();
        if (! $exists) {
            throw new BusinessRuleException('The chosen '.($kind === 'customer' ? 'customer' : 'product').' was not found.', 'FIX_TARGET_NOT_FOUND');
        }

        $fixes = (array) ($batch->code_fixes ?? []);
        $fixes[self::FIELDS[$kind]][$from] = $to;
        $batch->update(['code_fixes' => $fixes, 'status' => UploadBatchStatus::PARSING, 'progress_pct' => 0]);

        ParseUploadBatch::dispatch($batch->id);

        return $batch->fresh();
    }

    /**
     * Unknown customer and item codes in this upload, with how many rows use them and one example row.
     *
     * @return list<array{kind: string, code: string, rows: int, example: array<string, mixed>}>
     */
    private function problems(UploadBatch $batch): array
    {
        $found = [];

        UploadRow::query()
            ->where('batch_id', $batch->id)
            ->where('status', UploadRowStatus::ERROR->value)
            ->orderBy('row_number')
            ->get(['raw_json', 'mapped_json', 'error_messages'])
            ->each(function (UploadRow $row) use (&$found) {
                $messages = (array) ($row->error_messages ?? []);
                foreach (['customer' => self::UNKNOWN_CUSTOMER, 'item' => self::UNKNOWN_ITEM] as $kind => $message) {
                    $code = trim((string) data_get($row->mapped_json, self::FIELDS[$kind], ''));
                    if ($code === '' || ! in_array($message, $messages, true)) {
                        continue;
                    }
                    $key = $kind.'|'.$code;
                    $found[$key] ??= ['kind' => $kind, 'code' => $code, 'rows' => 0, 'example' => array_filter((array) $row->raw_json, fn ($v) => $v !== null && $v !== '')];
                    $found[$key]['rows']++;
                }
            });

        return array_slice(array_values($found), 0, self::MAX_PROBLEMS);
    }

    /**
     * @param  list<array{kind: string, code: string, rows: int, example: array<string, mixed>}>  $problems
     * @return list<array{kind: string, from: string, to: string, to_name: string, rows: int, confidence: string, reason: string}>
     */
    private function askAi(array $problems): array
    {
        $customers = Customer::query()->where('active', true)->get(['customer_code', 'name'])
            ->map(fn (Customer $c) => ['code' => (string) $c->customer_code, 'name' => (string) $c->name]);
        $products = Product::query()->get(['item_code', 'name'])
            ->map(fn (Product $p) => ['code' => (string) $p->item_code, 'name' => (string) $p->name]);

        $candidates = [];
        $questions = [];
        foreach ($problems as $i => $problem) {
            $pool = $problem['kind'] === 'customer' ? $customers : $products;
            $shortlist = $this->shortlist($pool, $problem['code'], $problem['example']);
            $candidates[$i] = $shortlist->pluck('name', 'code')->all();
            $questions[] = [
                'id' => $i,
                'kind' => $problem['kind'],
                'unknown_code' => $problem['code'],
                'example_row' => $problem['example'],
                'choices' => $shortlist->values()->all(),
            ];
        }

        $instructions = <<<'TXT'
        You help office staff of a food distribution company fix invoice files before import.
        Each problem is a customer code or item code from the file that does not exist in the system.
        For each problem, pick the one choice that is clearly the same customer or product (a typo, extra
        spaces or letters, an old code, or a name that matches the example row). Only pick from that
        problem's choices. If no choice is clearly the same, give an empty match: a wrong match would
        deliver goods to the wrong customer. Write the reason as one short plain sentence for non-technical
        staff, without field names or codes jargon.
        TXT;

        $schema = [
            'type' => 'object',
            'properties' => [
                'answers' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'match_code' => ['type' => 'string', 'description' => 'Code of the chosen choice, or empty string when none is clearly the same.'],
                            'confidence' => ['type' => 'string', 'enum' => ['high', 'medium', 'low']],
                            'reason' => ['type' => 'string'],
                        ],
                        'required' => ['id', 'match_code', 'confidence', 'reason'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['answers'],
            'additionalProperties' => false,
        ];

        try {
            $answer = $this->ai->askJson($instructions, (string) json_encode(['problems' => $questions], JSON_UNESCAPED_UNICODE), $schema);
        } catch (AiUnavailableException) {
            throw new BusinessRuleException('The AI helper is not available right now. Please try again in a few minutes.', 'AI_UNAVAILABLE');
        }

        $suggestions = [];
        foreach ((array) ($answer['answers'] ?? []) as $item) {
            $i = $item['id'] ?? null;
            $match = trim((string) ($item['match_code'] ?? ''));
            // Accept only a code we offered for this problem: never trust a made-up code.
            if (! is_int($i) || ! isset($problems[$i]) || $match === '' || ! array_key_exists($match, $candidates[$i])) {
                continue;
            }
            $suggestions[] = [
                'kind' => $problems[$i]['kind'],
                'from' => $problems[$i]['code'],
                'to' => $match,
                'to_name' => $candidates[$i][$match],
                'rows' => $problems[$i]['rows'],
                'confidence' => in_array($item['confidence'] ?? '', ['high', 'medium', 'low'], true) ? $item['confidence'] : 'low',
                'reason' => (string) ($item['reason'] ?? ''),
            ];
        }

        return $suggestions;
    }

    /**
     * The existing records that look most like the unknown code or the example row's text.
     *
     * @param  Collection<int, array{code: string, name: string}>  $pool
     * @param  array<string, mixed>  $example
     * @return Collection<int, array{code: string, name: string}>
     */
    private function shortlist(Collection $pool, string $code, array $example): Collection
    {
        $code = mb_strtolower($code);
        $texts = collect($example)->filter(fn ($v) => is_string($v) && mb_strlen(trim($v)) >= 3)
            ->map(fn ($v) => mb_strtolower(trim($v)))->values();

        return $pool->map(function (array $record) use ($code, $texts) {
            similar_text($code, mb_strtolower($record['code']), $codeScore);
            $nameScore = 0.0;
            foreach ($texts as $text) {
                similar_text($text, mb_strtolower($record['name']), $score);
                $nameScore = max($nameScore, $score);
            }
            $record['score'] = max($codeScore, $nameScore);

            return $record;
        })
            ->sortByDesc('score')
            ->take(self::CANDIDATES)
            ->map(fn (array $record) => ['code' => $record['code'], 'name' => $record['name']])
            ->values();
    }
}
