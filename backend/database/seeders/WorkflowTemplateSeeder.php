<?php

namespace Database\Seeders;

use App\Models\WorkflowTemplate;
use Illuminate\Database\Seeder;

class WorkflowTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $templates = [
            [
                'slug' => 'daily-executive-briefing',
                'name' => 'Daily Executive Briefing',
                'category' => 'Executive',
                'description' => 'Retrieves key emails, reviews today\'s calendar, identifies urgent tasks, and delivers a morning executive briefing.',
                'definition' => [
                    'trigger_config' => ['type' => 'scheduled', 'cron' => '0 7 * * 1-5'],
                    'nodes' => [
                        ['id' => 't1', 'type' => 'trigger', 'label' => 'Weekday 7:00 AM'],
                        ['id' => 'a1', 'type' => 'action', 'label' => 'Fetch Priority Emails & Calendar', 'config' => ['action' => 'email.summarize']],
                        ['id' => 'a2', 'type' => 'agent', 'label' => 'Executive Assistant Briefing', 'config' => ['agent' => 'Executive Assistant']],
                    ],
                    'edges' => [['source' => 't1', 'target' => 'a1'], ['source' => 'a1', 'target' => 'a2']],
                ],
            ],
            [
                'slug' => 'weekly-business-review',
                'name' => 'Weekly Business Review',
                'category' => 'Operations',
                'description' => 'Coordinates Finance, Marketing, Research, and Social Media agents to generate a consolidated weekly management report.',
                'definition' => [
                    'trigger_config' => ['type' => 'scheduled', 'cron' => '0 9 * * 1'],
                    'nodes' => [
                        ['id' => 't1', 'type' => 'trigger', 'label' => 'Monday 9:00 AM'],
                        ['id' => 'a1', 'type' => 'agent', 'label' => 'Cross-Department Analysis', 'config' => ['agent' => 'Executive Assistant']],
                        ['id' => 'ap1', 'type' => 'approval', 'label' => 'Owner Review & Sign-Off', 'config' => ['summary' => 'Approve Weekly Management Report']],
                    ],
                    'edges' => [['source' => 't1', 'target' => 'a1'], ['source' => 'a1', 'target' => 'ap1']],
                ],
            ],
            [
                'slug' => 'lead-management',
                'name' => 'Lead Management',
                'category' => 'Sales & Marketing',
                'description' => 'Captures incoming leads, categorizes priority, drafts personalized follow-ups, and requests approval before sending.',
                'definition' => [
                    'trigger_config' => ['type' => 'webhook'],
                    'nodes' => [
                        ['id' => 't1', 'type' => 'trigger', 'label' => 'New Lead Webhook'],
                        ['id' => 'c1', 'type' => 'condition', 'label' => 'Qualified Lead Check', 'config' => ['logic' => 'AND', 'rules' => [['field' => 'score', 'operator' => 'gte', 'value' => 50]]]],
                        ['id' => 'a1', 'type' => 'agent', 'label' => 'Draft Follow-Up', 'config' => ['agent' => 'Marketing Specialist']],
                        ['id' => 'ap1', 'type' => 'approval', 'label' => 'Approve External Email', 'config' => ['summary' => 'Approve outbound lead response']],
                    ],
                    'edges' => [['source' => 't1', 'target' => 'c1'], ['source' => 'c1', 'target' => 'a1'], ['source' => 'a1', 'target' => 'ap1']],
                ],
            ],
            [
                'slug' => 'social-media-content-pipeline',
                'name' => 'Social Media Content Pipeline',
                'category' => 'Marketing',
                'description' => 'Generates brand-aligned content ideas, captions, and calendar items, routes for approval, and publishes to connected accounts.',
                'definition' => [
                    'trigger_config' => ['type' => 'scheduled', 'cron' => '0 10 * * 1,3,5'],
                    'nodes' => [
                        ['id' => 't1', 'type' => 'trigger', 'label' => 'Mon/Wed/Fri Schedule'],
                        ['id' => 'a1', 'type' => 'agent', 'label' => 'Draft Social Content', 'config' => ['agent' => 'Social Media Manager']],
                        ['id' => 'ap1', 'type' => 'approval', 'label' => 'Brand Approval Gate', 'config' => ['summary' => 'Approve scheduled social post']],
                    ],
                    'edges' => [['source' => 't1', 'target' => 'a1'], ['source' => 'a1', 'target' => 'ap1']],
                ],
            ],
            [
                'slug' => 'software-development-assistant',
                'name' => 'Software Development Assistant',
                'category' => 'Engineering',
                'description' => 'Monitors GitHub issues, summarizes bugs, drafts proposed fixes, and requests human code review before merge.',
                'definition' => [
                    'trigger_config' => ['type' => 'event', 'event' => 'github.issue.opened'],
                    'nodes' => [
                        ['id' => 't1', 'type' => 'trigger', 'label' => 'GitHub Issue Opened'],
                        ['id' => 'a1', 'type' => 'agent', 'label' => 'Triage & Draft Fix', 'config' => ['agent' => 'Software Developer']],
                        ['id' => 'ap1', 'type' => 'approval', 'label' => 'PR Review Gate', 'config' => ['summary' => 'Approve Pull Request']],
                    ],
                    'edges' => [['source' => 't1', 'target' => 'a1'], ['source' => 'a1', 'target' => 'ap1']],
                ],
            ],
            [
                'slug' => 'meeting-preparation-followup',
                'name' => 'Meeting Preparation and Follow-up',
                'category' => 'Executive',
                'description' => 'Reviews upcoming calendar events, gathers context from emails/files, prepares agendas, and generates follow-up tasks.',
                'definition' => [
                    'trigger_config' => ['type' => 'event', 'event' => 'calendar.upcoming'],
                    'nodes' => [
                        ['id' => 't1', 'type' => 'trigger', 'label' => 'Upcoming Calendar Event'],
                        ['id' => 'a1', 'type' => 'agent', 'label' => 'Prepare Meeting Brief', 'config' => ['agent' => 'Executive Assistant']],
                    ],
                    'edges' => [['source' => 't1', 'target' => 'a1']],
                ],
            ],
            [
                'slug' => 'customer-support-workflow',
                'name' => 'Customer Support Workflow',
                'category' => 'Support',
                'description' => 'Categorizes incoming customer requests, searches workspace knowledge, drafts responses, and escalates sensitive cases.',
                'definition' => [
                    'trigger_config' => ['type' => 'webhook'],
                    'nodes' => [
                        ['id' => 't1', 'type' => 'trigger', 'label' => 'Support Ticket Received'],
                        ['id' => 'a1', 'type' => 'agent', 'label' => 'Draft Support Resolution', 'config' => ['agent' => 'IT Support']],
                    ],
                    'edges' => [['source' => 't1', 'target' => 'a1']],
                ],
            ],
        ];

        foreach ($templates as $tpl) {
            WorkflowTemplate::updateOrCreate(['slug' => $tpl['slug']], $tpl);
        }
    }
}
