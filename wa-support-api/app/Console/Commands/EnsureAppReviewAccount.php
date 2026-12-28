<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class EnsureAppReviewAccount extends Command
{
    protected $signature = 'app-review:ensure {--password= : Password for the review account}';

    protected $description = 'Create or refresh the App Store review staff account and sample chats';

    public function handle(): int
    {
        $password = (string) $this->option('password');
        if ($password === '') {
            $this->error('Pass --password=... so the review account is not given a default password.');

            return self::FAILURE;
        }

        $user = User::query()->updateOrCreate(
            ['email' => 'appreview@parrotcanada.site'],
            [
                'name' => 'App Review',
                'password' => Hash::make($password),
                'role' => UserRole::Agent,
                'email_verified_at' => now(),
                'mis_role' => null,
                'mis_admin_id' => null,
            ]
        );

        $samples = [
            [
                'phone' => '19995550100',
                'customer_name' => 'Sample Customer',
                'messages' => [
                    ['sender_type' => 'customer', 'content' => 'Hello, I would like information about a study permit consultation.'],
                    ['sender_type' => 'agent', 'content' => 'Thank you for contacting Parrot Canada. A staff member will help you with the next steps.'],
                    ['sender_type' => 'customer', 'content' => 'Can I book a call this week?'],
                ],
            ],
            [
                'phone' => '19995550101',
                'customer_name' => 'Demo Applicant',
                'messages' => [
                    ['sender_type' => 'customer', 'content' => 'Please confirm which documents I should prepare.'],
                    ['sender_type' => 'agent', 'content' => 'Please prepare your passport bio page and the latest school letter. This is sample review data only.'],
                ],
            ],
        ];

        foreach ($samples as $sample) {
            $conversation = Conversation::query()->updateOrCreate(
                ['phone' => $sample['phone']],
                [
                    'customer_name' => $sample['customer_name'],
                    'assigned_to' => $user->id,
                    'status' => 'open',
                    'unread_count' => 1,
                    'last_customer_message_at' => now()->subMinutes(12),
                    'last_message_at' => now()->subMinutes(5),
                    'last_message_preview' => $sample['messages'][array_key_last($sample['messages'])]['content'],
                ]
            );

            if ($conversation->messages()->count() === 0) {
                foreach ($sample['messages'] as $i => $message) {
                    Message::query()->create([
                        'conversation_id' => $conversation->id,
                        'sender_type' => $message['sender_type'],
                        'agent_user_id' => $message['sender_type'] === 'agent' ? $user->id : null,
                        'agent_name' => $message['sender_type'] === 'agent' ? $user->name : null,
                        'message_type' => 'text',
                        'content' => $message['content'],
                        'status' => 'delivered',
                        'created_at' => now()->subMinutes(20 - ($i * 5)),
                        'updated_at' => now()->subMinutes(20 - ($i * 5)),
                    ]);
                }
            }
        }

        $this->info('App Review account ready: appreview@parrotcanada.site');

        return self::SUCCESS;
    }
}
