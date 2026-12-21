<?php

namespace App\Integrations\Services;

use App\Integrations\Adapters\GenericOAuthIntegrationAdapter;
use App\Integrations\Contracts\IntegrationProviderInterface;
use RuntimeException;

class IntegrationRegistry
{
    public function catalog(): array
    {
        return [
            // Communication
            'gmail' => [
                'key' => 'gmail', 'name' => 'Gmail', 'category' => 'communication', 'auth_method' => 'oauth2',
                'auth_url' => 'https://accounts.google.com/o/oauth2/v2/auth',
                'token_url' => 'https://oauth2.googleapis.com/token',
                'health_url' => 'https://gmail.googleapis.com/gmail/v1/users/me/profile',
                'scopes' => ['https://www.googleapis.com/auth/gmail.readonly', 'https://www.googleapis.com/auth/gmail.compose'],
            ],
            'outlook' => [
                'key' => 'outlook', 'name' => 'Microsoft Outlook', 'category' => 'communication', 'auth_method' => 'oauth2',
                'auth_url' => 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize',
                'token_url' => 'https://login.microsoftonline.com/common/oauth2/v2.0/token',
                'health_url' => 'https://graph.microsoft.com/v1.0/me',
                'scopes' => ['Mail.Read', 'Mail.Send', 'offline_access'],
            ],
            'slack' => [
                'key' => 'slack', 'name' => 'Slack', 'category' => 'communication', 'auth_method' => 'oauth2',
                'auth_url' => 'https://slack.com/oauth/v2/authorize',
                'token_url' => 'https://slack.com/api/oauth.v2.access',
                'health_url' => 'https://slack.com/api/auth.test',
                'scopes' => ['channels:read', 'chat:write'],
            ],
            'microsoft_teams' => [
                'key' => 'microsoft_teams', 'name' => 'Microsoft Teams', 'category' => 'communication', 'auth_method' => 'oauth2',
                'auth_url' => 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize',
                'token_url' => 'https://login.microsoftonline.com/common/oauth2/v2.0/token',
                'health_url' => 'https://graph.microsoft.com/v1.0/me/joinedTeams',
                'scopes' => ['ChannelMessage.Send', 'Team.ReadBasic.All', 'offline_access'],
            ],
            // Calendar & Scheduling
            'google_calendar' => [
                'key' => 'google_calendar', 'name' => 'Google Calendar', 'category' => 'calendar', 'auth_method' => 'oauth2',
                'auth_url' => 'https://accounts.google.com/o/oauth2/v2/auth',
                'token_url' => 'https://oauth2.googleapis.com/token',
                'health_url' => 'https://www.googleapis.com/calendar/v3/users/me/calendarList',
                'scopes' => ['https://www.googleapis.com/auth/calendar.events'],
            ],
            'outlook_calendar' => [
                'key' => 'outlook_calendar', 'name' => 'Microsoft Outlook Calendar', 'category' => 'calendar', 'auth_method' => 'oauth2',
                'auth_url' => 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize',
                'token_url' => 'https://login.microsoftonline.com/common/oauth2/v2.0/token',
                'health_url' => 'https://graph.microsoft.com/v1.0/me/calendars',
                'scopes' => ['Calendars.ReadWrite', 'offline_access'],
            ],
            // File Management
            'google_drive' => [
                'key' => 'google_drive', 'name' => 'Google Drive', 'category' => 'files', 'auth_method' => 'oauth2',
                'auth_url' => 'https://accounts.google.com/o/oauth2/v2/auth',
                'token_url' => 'https://oauth2.googleapis.com/token',
                'health_url' => 'https://www.googleapis.com/drive/v3/about?fields=user',
                'scopes' => ['https://www.googleapis.com/auth/drive.file'],
            ],
            'onedrive' => [
                'key' => 'onedrive', 'name' => 'Microsoft OneDrive', 'category' => 'files', 'auth_method' => 'oauth2',
                'auth_url' => 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize',
                'token_url' => 'https://login.microsoftonline.com/common/oauth2/v2.0/token',
                'health_url' => 'https://graph.microsoft.com/v1.0/me/drive',
                'scopes' => ['Files.ReadWrite', 'offline_access'],
            ],
            'dropbox' => [
                'key' => 'dropbox', 'name' => 'Dropbox', 'category' => 'files', 'auth_method' => 'oauth2',
                'auth_url' => 'https://www.dropbox.com/oauth2/authorize',
                'token_url' => 'https://api.dropboxapi.com/oauth2/token',
                'health_url' => 'https://api.dropboxapi.com/2/users/get_current_account',
                'scopes' => ['files.content.read', 'files.content.write'],
            ],
            // Software Development
            'github' => [
                'key' => 'github', 'name' => 'GitHub', 'category' => 'development', 'auth_method' => 'oauth2',
                'auth_url' => 'https://github.com/login/oauth/authorize',
                'token_url' => 'https://github.com/login/oauth/access_token',
                'health_url' => 'https://api.github.com/user',
                'scopes' => ['repo', 'read:user'],
            ],
            // Social Media (linked with Phase 3)
            'instagram' => ['key' => 'instagram', 'name' => 'Instagram', 'category' => 'social_media', 'auth_method' => 'oauth2', 'auth_url' => 'https://www.facebook.com/v21.0/dialog/oauth', 'token_url' => 'https://graph.facebook.com/v21.0/oauth/access_token', 'scopes' => ['instagram_basic', 'instagram_content_publish']],
            'facebook' => ['key' => 'facebook', 'name' => 'Facebook', 'category' => 'social_media', 'auth_method' => 'oauth2', 'auth_url' => 'https://www.facebook.com/v21.0/dialog/oauth', 'token_url' => 'https://graph.facebook.com/v21.0/oauth/access_token', 'scopes' => ['pages_manage_posts', 'pages_read_engagement']],
            'linkedin' => ['key' => 'linkedin', 'name' => 'LinkedIn', 'category' => 'social_media', 'auth_method' => 'oauth2', 'auth_url' => 'https://www.linkedin.com/oauth/v2/authorization', 'token_url' => 'https://www.linkedin.com/oauth/v2/accessToken', 'scopes' => ['w_member_social', 'r_liteprofile']],
            'tiktok' => ['key' => 'tiktok', 'name' => 'TikTok', 'category' => 'social_media', 'auth_method' => 'oauth2', 'auth_url' => 'https://www.tiktok.com/v2/auth/authorize/', 'token_url' => 'https://open.tiktokapis.com/v2/oauth/token/', 'scopes' => ['video.publish']],
            'youtube' => ['key' => 'youtube', 'name' => 'YouTube', 'category' => 'social_media', 'auth_method' => 'oauth2', 'auth_url' => 'https://accounts.google.com/o/oauth2/v2/auth', 'token_url' => 'https://oauth2.googleapis.com/token', 'scopes' => ['https://www.googleapis.com/auth/youtube.upload']],
            'x' => ['key' => 'x', 'name' => 'X (Twitter)', 'category' => 'social_media', 'auth_method' => 'oauth2', 'auth_url' => 'https://twitter.com/i/oauth2/authorize', 'token_url' => 'https://api.twitter.com/2/oauth2/token', 'scopes' => ['tweet.read', 'tweet.write', 'offline.access']],
        ];
    }

    public function availableForUi(): array
    {
        return collect($this->catalog())->map(function (array $item) {
            $envKey = strtoupper($item['key']) . '_CLIENT_ID';
            return [
                'key' => $item['key'],
                'name' => $item['name'],
                'category' => $item['category'],
                'auth_method' => $item['auth_method'],
                'scopes' => $item['scopes'],
                'credential_status' => env($envKey) ? 'configured' : 'awaiting_credentials',
            ];
        })->values()->all();
    }

    public function resolve(string $providerKey): IntegrationProviderInterface
    {
        $catalog = $this->catalog();
        if (! isset($catalog[$providerKey])) {
            throw new RuntimeException("Unsupported integration provider [{$providerKey}].");
        }

        return new GenericOAuthIntegrationAdapter($catalog[$providerKey]);
    }
}
