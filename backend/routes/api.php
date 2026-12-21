<?php

use App\Http\Controllers\Api\AdminDashboardController;
use App\Http\Controllers\Api\AgentController;
use App\Http\Controllers\Api\AgentEngineController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AutonomousExecutionController;
use App\Http\Controllers\Api\BillingController;
use App\Http\Controllers\Api\EnterpriseController;
use App\Http\Controllers\Api\HealthCheckController;
use App\Http\Controllers\Api\IntegrationController;
use App\Http\Controllers\Api\IntelligenceController;
use App\Http\Controllers\Api\SocialMediaController;
use App\Http\Controllers\Api\TaskOrchestrationController;
use App\Http\Controllers\Api\TeamController;
use App\Http\Controllers\Api\WorkflowController;
use App\Http\Controllers\Api\WorkspaceController;
use Illuminate\Support\Facades\Route;

// Public health & auth endpoints
Route::prefix('v1')->group(function () {
    Route::get('/health', fn () => response()->json([
        'status' => 'ok',
        'service' => 'AI Workforce Hub API',
        'version' => '1.0.0',
    ]));
    Route::get('/health/deep', [HealthCheckController::class, 'deep']);

    Route::middleware('throttle:auth')->group(function () {
        Route::post('/auth/register-business', [AuthController::class, 'registerBusiness']);
        Route::post('/auth/login', [AuthController::class, 'login']);
    });

    // Public OAuth callback endpoint (validated via CSRF-resistant state token)
    Route::get('/integrations/{provider}/callback', [IntegrationController::class, 'callback']);
    // Payment gateway webhooks (signature-verified server-side)
    Route::post('/webhooks/{gateway}', [EnterpriseController::class, 'handleWebhook']);

    // Authenticated endpoints
    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::post('/invitations/accept', [TeamController::class, 'acceptInvitation']);

        // Super Administrator Dashboard API
        Route::prefix('admin')->middleware('super.admin')->group(function () {
            Route::get('/overview', [AdminDashboardController::class, 'overview']);
            Route::get('/businesses', [AdminDashboardController::class, 'businesses']);
            Route::get('/users', [AdminDashboardController::class, 'users']);
            Route::get('/subscriptions', [AdminDashboardController::class, 'subscriptions']);
            Route::get('/providers', [AdminDashboardController::class, 'providers']);
            Route::post('/providers/credentials', [AdminDashboardController::class, 'storePlatformCredential']);
            Route::post('/providers/{providerId}/health-check', [AdminDashboardController::class, 'healthCheckProvider']);
            Route::post('/models', [AdminDashboardController::class, 'storeModel']);
            Route::post('/agents', [AdminDashboardController::class, 'storePlatformAgent']);
            Route::get('/audit-logs', [AdminDashboardController::class, 'auditLogs']);
            Route::get('/settings', [AdminDashboardController::class, 'settings']);
            Route::post('/settings', [AdminDashboardController::class, 'updateSetting']);
        });

        // Multi-Tenant Business Owner Workspace API (strictly isolated via EnsureTenantAccess)
        Route::prefix('workspace')->middleware('tenant.access')->group(function () {
            Route::get('/overview', [WorkspaceController::class, 'overview']);
            Route::get('/models', [WorkspaceController::class, 'listModels']);
            Route::post('/models/route', [WorkspaceController::class, 'routeModel']);
            Route::get('/usage-analytics', [WorkspaceController::class, 'usageAnalytics']);
            Route::put('/settings', [WorkspaceController::class, 'updateSettings']);

            // Agents & Marketplace
            Route::get('/agents', [AgentController::class, 'index']);
            Route::post('/agents', [AgentController::class, 'store']);
            Route::get('/agents/{id}', [AgentController::class, 'show']);
            Route::put('/agents/{id}', [AgentController::class, 'update']);
            Route::delete('/agents/{id}', [AgentController::class, 'destroy']);
            Route::get('/marketplace', [AgentController::class, 'marketplace']);
            Route::post('/marketplace/{platformAgentId}/deploy', [AgentController::class, 'deployFromMarketplace']);

            // AI Workspace Chat
            Route::post('/agents/{agentId}/chat', [WorkspaceController::class, 'chatWithAgent'])
                ->middleware('throttle:ai-gateway');

            // Tasks, Workflows & Approvals
            Route::get('/orchestration', [TaskOrchestrationController::class, 'index']);
            Route::post('/tasks', [TaskOrchestrationController::class, 'storeTask']);
            Route::post('/tasks/{taskId}/retry', [TaskOrchestrationController::class, 'retryTask']);
            Route::post('/approvals/{approvalId}/review', [TaskOrchestrationController::class, 'reviewApproval']);

            // Knowledge Base & Integrations
            Route::get('/knowledge', [WorkspaceController::class, 'listKnowledge']);
            Route::post('/knowledge', [WorkspaceController::class, 'storeKnowledge']);
            Route::get('/integrations', [WorkspaceController::class, 'listIntegrations']);
            Route::post('/integrations', [WorkspaceController::class, 'storeIntegration']);

            // BYOK AI Provider Credentials
            Route::get('/provider-credentials', [WorkspaceController::class, 'listCredentials']);
            Route::post('/provider-credentials', [WorkspaceController::class, 'storeCredential']);

            // Billing & Credits
            Route::get('/billing', [BillingController::class, 'overview']);
            Route::post('/billing/subscribe', [BillingController::class, 'subscribe']);

            // Team Members
            Route::get('/team', [TeamController::class, 'index']);
            Route::post('/team/invite', [TeamController::class, 'invite']);
            Route::put('/team/members/{membershipId}/role', [TeamController::class, 'updateRole']);
            Route::delete('/team/members/{membershipId}', [TeamController::class, 'removeMember']);

            // Phase 3: Agent Engine, Memory, Tools, Orchestration, Teams & Monitoring
            Route::get('/tools', [AgentEngineController::class, 'listTools']);
            Route::get('/memories', [AgentEngineController::class, 'listMemories']);
            Route::post('/memories', [AgentEngineController::class, 'storeMemory']);
            Route::post('/memories/search', [AgentEngineController::class, 'searchMemories']);
            Route::delete('/memories/{id}', [AgentEngineController::class, 'deleteMemory']);
            Route::post('/agents/{agentId}/execute', [AgentEngineController::class, 'executeAgent'])
                ->middleware('throttle:ai-gateway');
            Route::post('/tasks/{taskId}/execute', [AgentEngineController::class, 'executeTask'])
                ->middleware('throttle:ai-gateway');
            Route::post('/delegations', [AgentEngineController::class, 'delegateTask']);
            Route::get('/teams', [AgentEngineController::class, 'listTeams']);
            Route::post('/teams', [AgentEngineController::class, 'storeTeam']);
            Route::get('/monitoring', [AgentEngineController::class, 'monitoring']);

            // Phase 3: Social Media Management Workspace
            Route::prefix('social')->group(function () {
                Route::get('/brand-profile', [SocialMediaController::class, 'getBrandProfile']);
                Route::put('/brand-profile', [SocialMediaController::class, 'upsertBrandProfile']);
                Route::get('/accounts', [SocialMediaController::class, 'listAccounts']);
                Route::post('/accounts', [SocialMediaController::class, 'connectAccount']);
                Route::get('/posts', [SocialMediaController::class, 'listPosts']);
                Route::post('/posts', [SocialMediaController::class, 'storePost']);
                Route::post('/posts/{postId}/approve', [SocialMediaController::class, 'approvePost']);
                Route::post('/posts/{postId}/publish', [SocialMediaController::class, 'publishPost']);
                Route::get('/analytics', [SocialMediaController::class, 'analytics']);
            });

            // Phase 4: Business Integrations, Workflow Automation & Autonomous Execution
            Route::get('/integrations/available', [IntegrationController::class, 'available']);
            Route::post('/integrations/{provider}/connect', [IntegrationController::class, 'connect']);
            Route::get('/integrations/{connectionId}', [IntegrationController::class, 'show']);
            Route::delete('/integrations/{connectionId}', [IntegrationController::class, 'destroy']);
            Route::post('/integrations/{connectionId}/test', [IntegrationController::class, 'test']);

            Route::get('/workflows', [WorkflowController::class, 'index']);
            Route::post('/workflows', [WorkflowController::class, 'store']);
            Route::get('/workflows/{workflowId}', [WorkflowController::class, 'show']);
            Route::put('/workflows/{workflowId}', [WorkflowController::class, 'update']);
            Route::delete('/workflows/{workflowId}', [WorkflowController::class, 'destroy']);
            Route::post('/workflows/{workflowId}/validate', [WorkflowController::class, 'validateWorkflow']);
            Route::post('/workflows/{workflowId}/activate', [WorkflowController::class, 'activate']);
            Route::post('/workflows/{workflowId}/pause', [WorkflowController::class, 'pause']);
            Route::post('/workflows/{workflowId}/execute', [WorkflowController::class, 'execute']);
            Route::get('/workflows/{workflowId}/executions', [WorkflowController::class, 'executions']);

            Route::post('/autonomous/execute', [AutonomousExecutionController::class, 'execute']);
            Route::get('/autonomous/{executionId}', [AutonomousExecutionController::class, 'show']);
            Route::post('/autonomous/{executionId}/pause', [AutonomousExecutionController::class, 'pause']);
            Route::post('/autonomous/{executionId}/resume', [AutonomousExecutionController::class, 'resume']);
            Route::post('/autonomous/{executionId}/cancel', [AutonomousExecutionController::class, 'cancel']);

            // Phase 5: Advanced Business Knowledge, RAG, Organizational Memory, BI & Agent Evaluation
            Route::get('/knowledge/bases', [IntelligenceController::class, 'listKnowledgeBases']);
            Route::post('/knowledge/bases', [IntelligenceController::class, 'storeKnowledgeBase']);
            Route::post('/knowledge/documents/{id}/reprocess', [IntelligenceController::class, 'reprocessDocument']);
            Route::delete('/knowledge/documents/{id}', [IntelligenceController::class, 'deleteDocument']);
            Route::post('/knowledge/search', [IntelligenceController::class, 'searchKnowledge']);
            Route::get('/business-profile', [IntelligenceController::class, 'getBusinessProfile']);
            Route::put('/business-profile', [IntelligenceController::class, 'upsertBusinessProfile']);
            Route::get('/organizational-memory', [IntelligenceController::class, 'listOrganizationalMemory']);
            Route::post('/organizational-memory', [IntelligenceController::class, 'storeOrganizationalMemory']);
            Route::post('/intelligence/query', [IntelligenceController::class, 'intelligenceQuery']);
            Route::get('/evaluations', [IntelligenceController::class, 'listEvaluations']);
            Route::post('/evaluations', [IntelligenceController::class, 'storeEvaluation']);
            Route::post('/evaluations/{id}/run', [IntelligenceController::class, 'runEvaluation']);
            Route::get('/agents/{agentId}/performance', [IntelligenceController::class, 'agentPerformance']);

            // Phase 6: Entitlements, Commercial Transactions, Developer API Keys & Enterprise Security
            Route::get('/entitlements', [EnterpriseController::class, 'entitlements']);
            Route::get('/billing/transactions', [EnterpriseController::class, 'transactions']);
            Route::get('/api-keys', [EnterpriseController::class, 'listApiKeys']);
            Route::post('/api-keys', [EnterpriseController::class, 'createApiKey']);
            Route::delete('/api-keys/{id}', [EnterpriseController::class, 'revokeApiKey']);
            Route::get('/enterprise/security-policy', [EnterpriseController::class, 'getSecurityPolicy']);
            Route::put('/enterprise/security-policy', [EnterpriseController::class, 'upsertSecurityPolicy']);
        });
    });
});
