<?php

namespace Tests\Feature;

use App\Enums\DeliveryType;
use App\Enums\Role;
use App\Enums\UploadRowStatus;
use App\Models\ExcelMapping;
use App\Models\UploadRow;
use App\Models\User;
use App\Services\Ai\AiJsonClient;
use App\Services\Ai\AiUnavailableException;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\MakesIdmsData;
use Tests\TestCase;

class UploadAiFixTest extends TestCase
{
    use MakesIdmsData, RefreshDatabase;

    /** @var list<array<string, mixed>> what the fake AI was asked */
    private array $questions = [];

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->user = User::factory()->create();
        $this->user->assignRole(Role::SALES->value);

        ExcelMapping::create([
            'name' => 'Test mapping', 'layout' => 'LINE', 'header_row' => 1, 'date_format' => 'Y-m-d', 'is_default' => true,
            'mapping' => ['invoice_no' => 'Invoice No', 'invoice_date' => 'Invoice Date', 'customer_code' => 'Customer Code', 'item_code' => 'Item Code', 'qty' => 'Qty', 'amount' => 'Amount'],
        ]);
    }

    /** @param  array<string, mixed>|null  $answer  null = the AI is not set up */
    private function fakeAi(?array $answer, bool $fails = false): void
    {
        $this->app->instance(AiJsonClient::class, new class($answer, $fails, $this->questions) implements AiJsonClient
        {
            public function __construct(private ?array $answer, private bool $fails, private array &$questions) {}

            public function isAvailable(): bool
            {
                return $this->answer !== null;
            }

            public function askJson(string $instructions, string $question, array $schema): array
            {
                $this->questions[] = json_decode($question, true);
                if ($this->fails) {
                    throw new AiUnavailableException('down');
                }

                return $this->answer;
            }
        });
    }

    private function upload(array $rows): int
    {
        $path = Storage::disk('local')->path('uploads/ai-test.xlsx');
        @mkdir(dirname($path), 0777, true);
        $sheet = (new Spreadsheet)->getActiveSheet();
        $sheet->fromArray([['Invoice No', 'Invoice Date', 'Customer Code', 'Item Code', 'Qty', 'Amount'], ...$rows], null, 'A1');
        (new Xlsx($sheet->getParent()))->save($path);

        return $this->actingAs($this->user, 'sanctum')->post('/api/v1/upload-batches', [
            'file' => new UploadedFile($path, 'ai-test.xlsx', null, null, true),
        ])->assertCreated()->json('data.id');
    }

    public function test_ai_suggests_existing_customer_and_accepted_fix_makes_rows_ready(): void
    {
        [$customer] = $this->makeCustomer($this->makeZone(), ['customer_code' => 'C-1001', 'name' => 'Lucky Supermarket']);
        $this->makeProduct(DeliveryType::NORMAL, ['item_code' => 'NRM-1']);
        $this->fakeAi(['answers' => [['id' => 0, 'match_code' => 'C-1001', 'confidence' => 'high', 'reason' => 'Same code with an extra space.']]]);

        $batchId = $this->upload([
            ['INV-1', '2026-12-15', 'C-1001 X', 'NRM-1', 2, 20],
            ['INV-1', '2026-12-15', 'C-1001 X', 'NRM-1', 3, 30],
        ]);
        $this->assertDatabaseHas('upload_batches', ['id' => $batchId, 'error_rows' => 2]);

        $this->actingAs($this->user, 'sanctum')->postJson("/api/v1/upload-batches/{$batchId}/fix-suggestions")
            ->assertOk()
            ->assertJsonPath('data.0.from', 'C-1001 X')
            ->assertJsonPath('data.0.to', 'C-1001')
            ->assertJsonPath('data.0.to_name', 'Lucky Supermarket')
            ->assertJsonPath('data.0.rows', 2);
        $this->assertSame('C-1001 X', $this->questions[0]['problems'][0]['unknown_code']);

        $this->actingAs($this->user, 'sanctum')->postJson("/api/v1/upload-batches/{$batchId}/fixes", ['kind' => 'customer', 'from' => 'C-1001 X', 'to' => $customer->customer_code])
            ->assertOk()
            ->assertJsonPath('data.status', 'VALIDATED') // sync queue: checked again at once
            ->assertJsonPath('data.ok_rows', 2)
            ->assertJsonPath('data.error_rows', 0);
    }

    public function test_made_up_codes_from_the_ai_are_ignored(): void
    {
        $this->makeCustomer($this->makeZone(), ['customer_code' => 'C-1001']);
        $this->makeProduct(DeliveryType::NORMAL, ['item_code' => 'NRM-1']);
        $this->fakeAi(['answers' => [['id' => 0, 'match_code' => 'C-9999', 'confidence' => 'high', 'reason' => 'Guess.']]]);

        $batchId = $this->upload([['INV-1', '2026-12-15', 'C-1002', 'NRM-1', 2, 20]]);

        $this->actingAs($this->user, 'sanctum')->postJson("/api/v1/upload-batches/{$batchId}/fix-suggestions")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_fix_must_point_to_an_existing_record(): void
    {
        $this->makeProduct(DeliveryType::NORMAL, ['item_code' => 'NRM-1']);
        $this->fakeAi(null);
        $batchId = $this->upload([['INV-1', '2026-12-15', 'C-1002', 'NRM-1', 2, 20]]);

        $this->actingAs($this->user, 'sanctum')->postJson("/api/v1/upload-batches/{$batchId}/fixes", ['kind' => 'customer', 'from' => 'C-1002', 'to' => 'NOPE'])
            ->assertStatus(422);
        $this->assertDatabaseHas('upload_batches', ['id' => $batchId, 'code_fixes' => null]);
    }

    public function test_plain_messages_when_ai_is_not_set_up_or_down(): void
    {
        $this->makeProduct(DeliveryType::NORMAL, ['item_code' => 'NRM-1']);
        $this->fakeAi(null);
        $batchId = $this->upload([['INV-1', '2026-12-15', 'C-1002', 'NRM-1', 2, 20]]);

        $this->actingAs($this->user, 'sanctum')->getJson("/api/v1/upload-batches/{$batchId}")->assertJsonPath('data.ai_enabled', false);
        $this->actingAs($this->user, 'sanctum')->postJson("/api/v1/upload-batches/{$batchId}/fix-suggestions")
            ->assertStatus(422)->assertJsonPath('code', 'AI_NOT_SET_UP');

        $this->fakeAi(['answers' => []], fails: true);
        $this->actingAs($this->user, 'sanctum')->postJson("/api/v1/upload-batches/{$batchId}/fix-suggestions")
            ->assertStatus(422)->assertJsonPath('code', 'AI_UNAVAILABLE');
        $this->assertSame(UploadRowStatus::ERROR->value, UploadRow::query()->where('batch_id', $batchId)->value('status')->value);
    }
}
