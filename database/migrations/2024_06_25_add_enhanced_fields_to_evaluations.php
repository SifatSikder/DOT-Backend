<?php


use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddEnhancedFieldsToEvaluations extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('evaluations', function (Blueprint $table) {
            // AI System Classification
            $table->string('ai_system_type')->nullable()->after('category')
                  ->comment('Type of AI system: chatbots, predictive, computer_vision, autonomous, data_analysis, not_sure');
            
            // Regulatory Context
            $table->string('operating_region')->nullable()->after('ai_system_type')
                  ->comment('Operating region: europe, usa, global, other');
            
            $table->string('decision_type')->nullable()->after('operating_region')
                  ->comment('Decision making type: automatic, human_review, business_only');
            
            $table->string('customer_facing')->nullable()->after('decision_type')
                  ->comment('Customer interaction: direct, indirect, internal');
            
            // Risk Calculation
            $table->decimal('risk_multiplier', 3, 2)->default(1.00)->after('customer_facing')
                  ->comment('Risk multiplier based on regulatory context');
            
            // Compliance Tracking
            $table->json('compliance_status')->nullable()->after('risk_multiplier')
                  ->comment('Regulatory compliance status and requirements');
            
            $table->json('priority_actions')->nullable()->after('compliance_status')
                  ->comment('Generated priority actions for risk mitigation');
            
            // Enhanced Metadata
            $table->boolean('requires_conformity_assessment')->default(false)->after('priority_actions')
                  ->comment('Whether system requires EU AI Act conformity assessment');
            
            $table->string('risk_classification')->nullable()->after('requires_conformity_assessment')
                  ->comment('EU AI Act risk classification: prohibited, high, limited, minimal');
            
            // Monitoring and Review
            $table->timestamp('last_compliance_review')->nullable()->after('risk_classification')
                  ->comment('Last compliance status review date');
            
            $table->timestamp('next_review_due')->nullable()->after('last_compliance_review')
                  ->comment('Next scheduled review date');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('evaluations', function (Blueprint $table) {
            $table->dropColumn([
                'ai_system_type',
                'operating_region', 
                'decision_type',
                'customer_facing',
                'risk_multiplier',
                'compliance_status',
                'priority_actions',
                'requires_conformity_assessment',
                'risk_classification',
                'last_compliance_review',
                'next_review_due'
            ]);
        });
    }
}
?>