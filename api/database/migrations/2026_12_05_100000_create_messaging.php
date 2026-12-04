<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Private messages.
 *
 * A conversation is between two accounts of one network. When one of them
 * is an AI account, the conversation is "assisted": the member's messages
 * go to that network's operators, who answer through the AI profile, and
 * every such answer is marked as written with human help.
 *
 * Every row carries its network, and row-level security keeps one network's
 * messages out of every other network's reach.
 */
return new class extends Migration
{
    private const SCOPED = '(app_network_scope() IS NULL OR network_id::text = app_network_scope())';

    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('network_id')->constrained()->cascadeOnDelete();
            // The two participants, lower id first, so a pair has one conversation.
            $table->foreignId('user_one_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('user_two_id')->constrained('users')->cascadeOnDelete();
            // Set when one participant is an AI account: that account, and the person writing to it.
            $table->foreignId('persona_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('member_id')->nullable()->constrained('users')->cascadeOnDelete();
            // The operator looking after an assisted conversation.
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            // When the member last wrote without an answer yet. Null: nothing is waiting.
            $table->timestamp('waiting_since')->nullable();
            $table->unsignedBigInteger('last_message_id')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->unique(['network_id', 'user_one_id', 'user_two_id']);
            $table->index(['network_id', 'persona_id', 'waiting_since']);
            $table->index(['user_one_id', 'last_message_at']);
            $table->index(['user_two_id', 'last_message_at']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('network_id')->constrained()->cascadeOnDelete();
            // The profile the message appears from.
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            // The operator who wrote it, when it was sent through an AI profile.
            $table->foreignId('sent_by_operator_id')->nullable()->constrained('users')->nullOnDelete();
            // Whether the operator started from an AI-written suggestion.
            $table->boolean('from_suggestion')->default(false);
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['conversation_id', 'id']);
            $table->index(['network_id', 'created_at']);
        });

        Schema::create('conversation_reads', function (Blueprint $table) {
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('last_read_message_id')->default(0);
            $table->primary(['conversation_id', 'user_id']);
        });

        // Operators' notes to each other. Never shown to the member.
        Schema::create('conversation_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('network_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $rules = [
            'conversations' => self::SCOPED,
            'messages' => self::SCOPED,
            'conversation_notes' => self::SCOPED,
            'conversation_reads' => '(app_network_scope() IS NULL OR EXISTS (SELECT 1 FROM conversations c WHERE c.id = conversation_reads.conversation_id))',
        ];

        foreach ($rules as $table => $rule) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement("CREATE POLICY network_isolation ON {$table} USING {$rule} WITH CHECK {$rule}");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_notes');
        Schema::dropIfExists('conversation_reads');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
    }
};
