<?php

namespace Tests\Unit;

use App\Models\Notification;
use App\Services\FirebaseMessaging;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FirebaseMessagingTest extends TestCase
{
    public function test_it_targets_the_installation_and_sends_a_branded_event_preview(): void
    {
        $credentials = tempnam(sys_get_temp_dir(), 'complitrack_fcm_');
        try {
            file_put_contents($credentials, "[req]\ndistinguished_name = subject\n[subject]\n");
            $keyOptions = [
                'config' => $credentials,
                'private_key_type' => OPENSSL_KEYTYPE_RSA,
                'private_key_bits' => 2048,
            ];
            $key = openssl_pkey_new($keyOptions);
            $this->assertNotFalse($key);
            $this->assertTrue(openssl_pkey_export($key, $privateKey, null, $keyOptions));
            file_put_contents($credentials, json_encode([
                'client_email' => 'push@example.iam.gserviceaccount.com',
                'private_key' => $privateKey,
            ], JSON_THROW_ON_ERROR));

            config([
                'services.fcm.project_id' => 'test-project',
                'services.fcm.credentials' => $credentials,
            ]);

            $endpoint = 'https://fcm.googleapis.com/v1/projects/test-project/messages:send';
            Http::preventStrayRequests();
            Http::fake([
                'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake-token', 'expires_in' => 3600]),
                $endpoint => Http::sequence()
                    ->push(['name' => 'projects/test-project/messages/test'])
                    ->push(['error' => ['details' => [['errorCode' => 'UNREGISTERED']]]], 404),
            ]);

            $sender = app(FirebaseMessaging::class);
            $fid = 'c'.str_repeat('a', 21);
            $id = str_repeat('1', 24);
            $notification = new Notification([
                'title' => 'Evidence requested',
                'message' => "IQA-123:\nPlease upload the attendance sheet.",
            ]);
            $notification->setAttribute('_id', $id);
            $this->assertTrue($sender->send($fid, $notification));

            $notification->title = 'Audit meeting';
            $notification->announcement = ['details' => ['what' => 'Meet at 10 AM.']];
            $this->assertFalse($sender->send($fid, $notification));

            Http::assertSentCount(3);
            Http::assertSent(fn (Request $request) => $request->url() === $endpoint
                && $request->hasHeader('Authorization', 'Bearer fake-token')
                && $request['message']['fid'] === $fid
                && $request['message']['data'] === ['notificationId' => $id]
                && $request['message']['android']['notification']['icon'] === 'ic_stat_complitrack'
                && $request['message']['android']['notification']['visibility'] === 'PRIVATE'
                && $request['message']['notification']['title'] === 'Evidence requested'
                && $request['message']['notification']['body'] === 'IQA-123: Please upload the attendance sheet.');
            Http::assertSent(fn (Request $request) => $request->url() === $endpoint
                && $request['message']['notification'] === ['title' => 'Audit meeting', 'body' => 'Meet at 10 AM.']);
        } finally {
            unlink($credentials);
        }
    }
}
