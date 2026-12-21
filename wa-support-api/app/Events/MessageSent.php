<?php

namespace App\Events;

use App\Models\Message;
use App\Support\AgentMessageAttribution;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessageSent implements ShouldBroadcastNow
{
    use Dispatchable, SerializesModels;

    public Message $message;

    /**
     * Create a new event instance.
     */
    public function __construct(Message $message)
    {
        // Always use fresh model to avoid stale data
        $this->message = $message->fresh();
    }

    /**
     * Broadcast channel
     */
    public function broadcastOn(): Channel
    {
        return new Channel('chat.' . $this->message->conversation_id);
    }

    /**
     * Event name (Flutter listens to this)
     */
    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    /**
     * Payload sent to frontend (MUST match Flutter model)
     */
    public function broadcastWith(): array
    {
        $m = $this->message;

        return [
            'id' => $m->id,
            'conversation_id' => $m->conversation_id,
            'sender_type' => $m->sender_type,
            'message_type' => $m->message_type,
            'content' => AgentMessageAttribution::displayContent($m->content, $m->sender_type, $m->agent_name),
            'agent_name' => $m->agent_name,
            'agent_user_id' => $m->agent_user_id,
            'media_url' => $m->media_url,
            'mime_type' => $m->mime_type,
            'file_name' => $m->file_name,
            'status' => $m->status,
            'created_at' => optional($m->created_at)->toIso8601String(),
        ];
    }
}