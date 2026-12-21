<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Knowledge Bases
        Schema::create('knowledge_bases', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('department', 100)->default('General');
            $table->text('description')->nullable();
            $table->string('classification', 40)->default('workspace'); // workspace, department_restricted, agent_restricted, confidential, highly_restricted
            $table->json('allowed_agent_ids')->nullable();
            $table->string('status', 32)->default('active');
            $table->timestamps();

            $table->index(['tenant_id', 'department']);
        });

        // 2. Extend existing `knowledge_documents`
        Schema::table('knowledge_documents', function (Blueprint $table) {
            $table->foreignId('knowledge_base_id')->nullable()->after('tenant_id')->constrained('knowledge_bases')->nullOnDelete();
            $table->string('source_type', 40)->default('upload')->after('title'); // upload, manual, url, google_drive, onedrive, dropbox, report
            $table->string('category', 80)->default('General')->after('source_type');
            $table->string('classification', 40)->default('workspace')->after('category');
            $table->json('allowed_agent_ids')->nullable()->after('classification');
            $table->unsignedInteger('version')->default(1)->after('status');
            $table->text('processing_error')->nullable()->after('version');
        });

        // 3. Knowledge Chunks & Embeddings (pgvector-compatible JSON vector fallback)
        Schema::create('knowledge_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('knowledge_document_id')->constrained('knowledge_documents')->cascadeOnDelete();
            $table->foreignId('knowledge_base_id')->nullable()->constrained('knowledge_bases')->nullOnDelete();
            $table->unsignedInteger('chunk_index');
            $table->string('section_label', 120)->nullable();
            $table->longText('content');
            $table->unsignedInteger('token_count')->default(0);
            $table->string('embedding_provider', 64)->default('local_deterministic');
            $table->string('embedding_model', 100)->default('portable-v1');
            $table->json('embedding_vector')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'knowledge_document_id']);
            $table->index(['tenant_id', 'knowledge_base_id']);
        });

        // 4. Business Profile & Knowledge Graph Entities
        Schema::create('business_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->string('company_name', 150);
            $table->string('industry', 100)->nullable();
            $table->text('business_description')->nullable();
            $table->json('products_services')->nullable();
            $table->text('target_customers')->nullable();
            $table->json('business_objectives')->nullable();
            $table->json('departments')->nullable();
            $table->json('operating_policies')->nullable();
            $table->json('terminology')->nullable();
            $table->json('strategic_priorities')->nullable();
            $table->timestamps();
        });

        Schema::create('business_entities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('source_document_id')->nullable()->constrained('knowledge_documents')->nullOnDelete();
            $table->string('entity_type', 64); // customer, product, service, project, department, supplier, financial, person, organization
            $table->string('name', 160);
            $table->json('attributes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'entity_type', 'name']);
        });

        Schema::create('business_entity_relationships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('from_entity_id')->constrained('business_entities')->cascadeOnDelete();
            $table->foreignId('to_entity_id')->constrained('business_entities')->cascadeOnDelete();
            $table->string('relationship_type', 80); // purchased, owns, invoices, belongs_to, supplies
            $table->foreignId('source_document_id')->nullable()->constrained('knowledge_documents')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'from_entity_id', 'to_entity_id']);
        });

        // 5. Agent Evaluation Framework
        Schema::create('agent_evaluations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->json('test_cases'); // [{prompt, expected_keywords, max_latency_ms}]
            $table->string('status', 32)->default('active');
            $table->timestamps();

            $table->index(['tenant_id', 'agent_id']);
        });

        Schema::create('evaluation_runs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('agent_evaluation_id')->constrained('agent_evaluations')->cascadeOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->unsignedInteger('agent_version')->default(1);
            $table->unsignedInteger('total_cases')->default(0);
            $table->unsignedInteger('passed_cases')->default(0);
            $table->decimal('score_percentage', 5, 2)->default(0);
            $table->boolean('regression_detected')->default(false);
            $table->json('case_results')->nullable();
            $table->string('status', 32)->default('completed');
            $table->timestamps();

            $table->index(['tenant_id', 'agent_evaluation_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evaluation_runs');
        Schema::dropIfExists('agent_evaluations');
        Schema::dropIfExists('business_entity_relationships');
        Schema::dropIfExists('business_entities');
        Schema::dropIfExists('business_profiles');
        Schema::dropIfExists('knowledge_chunks');

        Schema::table('knowledge_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('knowledge_base_id');
            $table->dropColumn(['source_type', 'category', 'classification', 'allowed_agent_ids', 'version', 'processing_error']);
        });

        Schema::dropIfExists('knowledge_bases');
    }
};
