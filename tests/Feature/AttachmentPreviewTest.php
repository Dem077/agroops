<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\MessageAttachment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AttachmentPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_shared_photos_open_inline_with_a_separate_download_and_remain_private(): void
    {
        Storage::fake('local');
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $outside = User::factory()->create(['role' => 'admin']);
        $conversation = Conversation::create(['type' => 'direct', 'created_by' => $sender->id]);
        $conversation->participants()->attach([$sender->id, $recipient->id]);
        $this->actingAs($sender)->post('/messages/'.$conversation->id, ['client_token' => (string) Str::uuid(), 'attachments' => [UploadedFile::fake()->image('shared-photo.jpg')]])->assertRedirect();
        $file = MessageAttachment::firstOrFail();
        $this->actingAs($recipient)->get('/messages/'.$conversation->id)->assertOk()->assertSee('data-image-preview', false)->assertSee('data-image-download', false);
        $response = $this->get('/attachments/'.$file->id.'?inline=1')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringNotContainsString('attachment;', $response->headers->get('Content-Disposition', ''));
        $this->get('/attachments/'.$file->id)->assertDownload('shared-photo.jpg');
        $this->actingAs($outside)->get('/attachments/'.$file->id.'?inline=1')->assertNotFound();
    }
}
