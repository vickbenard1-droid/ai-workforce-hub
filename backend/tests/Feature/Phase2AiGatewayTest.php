<?php

namespace Tests\Feature;

use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\CreditTransaction;
use App\Models\CreditWallet;
use App\Models\ExecutionRecord;
use App\Models\ProviderCredential;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AiGateway\AiModelGateway;
use App\Services\AiGateway\DTO\AiRequest;
use App\Services\AiGateway\ModelRouter;
use App\Services\AiGateway\ProviderHealthService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class Phase2AiGatewayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_openai_anthropic_gemini_hermes_and_generic_compatible_adapters_succeed(): void
    {
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'OpenAI reply', 'tool_calls' => []]]],
                'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 20, 'total_tokens' => 30],
            ], 200),
            'https://api.anthropic.com/v1/messages' => Http::response([
                'content' => [['type' => 'text', 'text' => 'Claude reply']],
                'usage' => ['input_tokens' => 15, 'output_tokens' => 25],
            ], 200),
            'https://generativelanguage.googleapis.com/v1beta/models/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'Gemini reply']]]]],
                'usageMetadata' => ['promptTokenCount' => 12, 'candidatesTokenCount' => 18, 'totalTokenCount' => 30],
            ], 200),
            'https://inference-api.nousresearch.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'Hermes reply']]],
                'usage' => ['prompt_tokens' => 8, 'completion_tokens' => 12, 'total_tokens' => 20],
            ], 200),
            'https://custom-llm.example.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'Generic compatible reply']]],
                'usage' => ['prompt_tokens' => 5, 'completion_tokens' => 5, 'total_tokens' => 10],
            ], 200),
        ]);

        $gateway = app(AiModelGateway::class);
        $req = new AiRequest(modelKey: 'test-model', messages: [['role' => 'user', 'content' => 'Hello']]);

        $this->assertEquals('OpenAI reply', $gateway->resolveAdapter('openai')->chat($req, 'sk-test')->content);
        $this->assertEquals('Claude reply', $gateway->resolveAdapter('anthropic')->chat($req, 'ant-test')->content);
        $this->assertEquals('Gemini reply', $gateway->resolveAdapter('gemini')->chat($req, 'gem-test')->content);
        $this->assertEquals('Hermes reply', $gateway->resolveAdapter('hermes')->chat($req, 'hermes-test')->content);
        $this->assertEquals(
            'Generic compatible reply',
            $gateway->resolveAdapter('openai_compatible', 'custom', 'https://custom-llm.example.com/v1')
                ->chat($req, 'custom-key', 'https://custom-llm.example.com/v1')->content
        );
    }

    public function test_streaming_responses_emit_chunks_for_openai_anthropic_and_gemini(): void
    {
        $openaiSse = "data: " . json_encode(['choices' => [['delta' => ['content' => 'Hello ']]]]) . "\n\n"
            . "data: " . json_encode(['choices' => [['delta' => ['content' => 'World']]], 'usage' => ['prompt_tokens' => 5, 'completion_tokens' => 5, 'total_tokens' => 10]]) . "\n\n"
            . "data: [DONE]\n\n";

        $anthropicSse = "data: " . json_encode(['type' => 'message_start', 'message' => ['usage' => ['input_tokens' => 7]]]) . "\n\n"
            . "data: " . json_encode(['type' => 'content_block_delta', 'delta' => ['type' => 'text_delta', 'text' => 'Claude ']]) . "\n\n"
            . "data: " . json_encode(['type' => 'content_block_delta', 'delta' => ['type' => 'text_delta', 'text' => 'Stream']]) . "\n\n"
            . "data: " . json_encode(['type' => 'message_delta', 'usage' => ['output_tokens' => 9]]) . "\n\n";

        $geminiSse = "data: " . json_encode(['candidates' => [['content' => ['parts' => [['text' => 'Gemini ']]]]]]) . "\n\n"
            . "data: " . json_encode(['candidates' => [['content' => ['parts' => [['text' => 'Stream']]]]], 'usageMetadata' => ['promptTokenCount' => 4, 'candidatesTokenCount' => 6, 'totalTokenCount' => 10]]) . "\n\n";

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response($openaiSse, 200, ['Content-Type' => 'text/event-stream']),
            'https://api.anthropic.com/v1/messages' => Http::response($anthropicSse, 200, ['Content-Type' => 'text/event-stream']),
            'https://generativelanguage.googleapis.com/v1beta/models/*' => Http::response($geminiSse, 200, ['Content-Type' => 'text/event-stream']),
        ]);

        $gateway = app(AiModelGateway::class);
        $req = new AiRequest(modelKey: 'test-model', messages: [['role' => 'user', 'content' => 'Stream test']], stream: true);

        $chunks = [];
        $res1 = $gateway->resolveAdapter('openai')->stream($req, 'sk-test', function ($c) use (&$chunks) {
            $chunks[] = $c;
        });
        $this->assertEquals(['Hello ', 'World'], $chunks);
        $this->assertEquals('Hello World', $res1->content);
        $this->assertEquals(10, $res1->totalTokens);

        $anthChunks = [];
        $res2 = $gateway->resolveAdapter('anthropic')->stream($req, 'ant-test', function ($c) use (&$anthChunks) {
            $anthChunks[] = $c;
        });
        $this->assertEquals('Claude Stream', $res2->content);
        $this->assertEquals(16, $res2->totalTokens);

        $gemChunks = [];
        $res3 = $gateway->resolveAdapter('gemini')->stream($req, 'gem-test', function ($c) use (&$gemChunks) {
            $gemChunks[] = $c;
        });
        $this->assertEquals('Gemini Stream', $res3->content);
        $this->assertEquals(10, $res3->totalTokens);
    }

    public function test_tool_calling_extraction_across_openai_anthropic_and_gemini(): void
    {
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => '',
                        'tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'get_invoice', 'arguments' => '{"id":42}']]],
                    ],
                ]],
                'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 10, 'total_tokens' => 20],
            ], 200),
            'https://api.anthropic.com/v1/messages' => Http::response([
                'content' => [['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'get_invoice', 'input' => ['id' => 42]]],
                'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
            ], 200),
            'https://generativelanguage.googleapis.com/v1beta/models/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['functionCall' => ['name' => 'get_invoice', 'args' => ['id' => 42]]]]]]],
                'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 10, 'totalTokenCount' => 20],
            ], 200),
        ]);

        $gateway = app(AiModelGateway::class);
        $tools = [['type' => 'function', 'function' => ['name' => 'get_invoice', 'description' => 'Fetch invoice']]];
        $req = new AiRequest(modelKey: 'test', messages: [['role' => 'user', 'content' => 'Get invoice 42']], tools: $tools);

        $this->assertCount(1, $gateway->resolveAdapter('openai')->chat($req, 'k')->toolCalls);
        $this->assertCount(1, $gateway->resolveAdapter('anthropic')->chat($req, 'k')->toolCalls);
        $this->assertCount(1, $gateway->resolveAdapter('gemini')->chat($req, 'k')->toolCalls);
    }

    public function test_model_routing_supports_manual_auto_capabilities_cost_and_entitlements(): void
    {
        $router = app(ModelRouter::class);
        $gpt4o = AiModel::where('model_key', 'gpt-4o')->firstOrFail();
        $novaTenant = Tenant::where('name', 'Nova Health Systems')->firstOrFail(); // Starter plan

        // Manual routing
        $manual = $router->select(['mode' => 'manual', 'manual_model_id' => $gpt4o->id]);
        $this->assertEquals($gpt4o->id, $manual->id);

        // Capability filtering (json_mode -> GPT-4o)
        $jsonModel = $router->select(['required_capabilities' => ['json_mode']]);
        $this->assertEquals('gpt-4o', $jsonModel->model_key);

        // Cost constraint (max 1 credit/1k -> Hermes 3)
        $cheapModel = $router->select(['max_credits_per_1k' => 1]);
        $this->assertEquals('Hermes-3-Llama-3.1-70B', $cheapModel->model_key);

        // Starter entitlement cap (<= 2 credits/1k)
        $starterModel = $router->select(['tenant' => $novaTenant, 'task_type' => 'general']);
        $this->assertLessThanOrEqual(2, $starterModel->credits_per_1k_tokens);
    }

    public function test_provider_fallback_token_accounting_and_idempotent_credit_deduction(): void
    {
        $acme = Tenant::where('name', 'Acme FinTech Ltd')->firstOrFail();
        $openai = AiProvider::where('slug', 'openai')->firstOrFail();
        $anthropic = AiProvider::where('slug', 'anthropic')->firstOrFail();
        $gpt4o = AiModel::where('model_key', 'gpt-4o')->firstOrFail();

        ProviderCredential::create([
            'tenant_id' => null,
            'ai_provider_id' => $openai->id,
            'mode' => 'platform',
            'encrypted_api_key' => 'sk-openai-platform-secret',
            'key_hint' => '...cret',
            'is_active' => true,
        ]);

        ProviderCredential::create([
            'tenant_id' => null,
            'ai_provider_id' => $anthropic->id,
            'mode' => 'platform',
            'encrypted_api_key' => 'sk-anthropic-platform-secret',
            'key_hint' => '...cret',
            'is_active' => true,
        ]);

        // OpenAI fails with 503, Anthropic succeeds as fallback
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response(['error' => 'Service Unavailable'], 503),
            'https://api.anthropic.com/v1/messages' => Http::response([
                'content' => [['type' => 'text', 'text' => 'Fallback response from Claude']],
                'usage' => ['input_tokens' => 500, 'output_tokens' => 500],
            ], 200),
        ]);

        $walletBefore = CreditWallet::withoutGlobalScope('tenant')->where('tenant_id', $acme->id)->firstOrFail()->balance;
        $gateway = app(AiModelGateway::class);
        $req = new AiRequest(modelKey: 'gpt-4o', messages: [['role' => 'user', 'content' => 'Analyze Q4 KPIs']]);

        $res = $gateway->execute($gpt4o, $req, $acme->id, null, null, null, null, 'idem-key-001');

        $this->assertTrue($res->usedFallback);
        $this->assertEquals('anthropic', $res->providerSlug);
        $this->assertEquals(1000, $res->totalTokens);

        $walletAfterFirst = CreditWallet::withoutGlobalScope('tenant')->where('tenant_id', $acme->id)->firstOrFail()->balance;
        $this->assertEquals($walletBefore - 3, $walletAfterFirst); // Claude 3.5 Sonnet = 3 credits/1k

        // Re-running with the SAME idempotency_key must NOT deduct credits a second time
        $gateway->execute($gpt4o, $req, $acme->id, null, null, null, null, 'idem-key-001');
        $walletAfterDuplicate = CreditWallet::withoutGlobalScope('tenant')->where('tenant_id', $acme->id)->firstOrFail()->balance;
        $this->assertEquals($walletAfterFirst, $walletAfterDuplicate);
        $this->assertEquals(1, CreditTransaction::withoutGlobalScope('tenant')->where('idempotency_key', 'idem-key-001')->count());
        $this->assertEquals(1, ExecutionRecord::withoutGlobalScope('tenant')->where('idempotency_key', 'idem-key-001')->count());
    }

    public function test_byok_credential_isolation_and_secret_redaction_on_failure(): void
    {
        $acme = Tenant::where('name', 'Acme FinTech Ltd')->firstOrFail();
        $nova = Tenant::where('name', 'Nova Health Systems')->firstOrFail();
        $openai = AiProvider::where('slug', 'openai')->firstOrFail();
        $gpt4o = AiModel::where('model_key', 'gpt-4o')->firstOrFail();

        $acmeSecret = 'sk-acme-private-byok-key-9999';
        ProviderCredential::create([
            'tenant_id' => $acme->id,
            'ai_provider_id' => $openai->id,
            'mode' => 'byok',
            'encrypted_api_key' => $acmeSecret,
            'key_hint' => '...9999',
            'is_active' => true,
        ]);

        $gateway = app(AiModelGateway::class);

        // Acme resolves its own BYOK key
        $this->assertEquals($acmeSecret, $gateway->resolveCredential($openai, $acme->id)?->encrypted_api_key);
        // Nova MUST NOT resolve Acme's BYOK key
        $this->assertNull($gateway->resolveCredential($openai, $nova->id));

        // If provider echoes the key in an error body, gateway MUST redact it
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response("Invalid key: {$acmeSecret}", 401),
        ]);

        try {
            $gateway->execute($gpt4o, new AiRequest(modelKey: 'gpt-4o', messages: [['role' => 'user', 'content' => 'Hi']]), $acme->id);
            $this->fail('Expected RuntimeException on 401');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString($acmeSecret, $e->getMessage());
            $this->assertStringContainsString('[REDACTED]', $e->getMessage());
        }
    }

    public function test_provider_health_monitoring_updates_status_and_latency(): void
    {
        $openai = AiProvider::where('slug', 'openai')->firstOrFail();
        ProviderCredential::create([
            'tenant_id' => null,
            'ai_provider_id' => $openai->id,
            'mode' => 'platform',
            'encrypted_api_key' => 'sk-health-key',
            'key_hint' => '...-key',
            'is_active' => true,
        ]);

        Http::fake([
            'https://api.openai.com/v1/models' => Http::response(['data' => []], 200),
        ]);

        $health = app(ProviderHealthService::class)->checkProvider($openai);

        $this->assertTrue($health['healthy']);
        $this->assertEquals('active', $openai->fresh()->status);
        $this->assertNotNull($openai->fresh()->last_health_check_at);
    }
}
