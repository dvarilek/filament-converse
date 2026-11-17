<?php

use Dvarilek\FilamentConverse\Actions\CreateConversation;
use Dvarilek\FilamentConverse\Livewire\ConversationManager;
use Dvarilek\FilamentConverse\Models\Conversation;
use Dvarilek\FilamentConverse\Models\Message;
use Dvarilek\FilamentConverse\Schemas\Components\Actions\DeleteMessageAction;
use Dvarilek\FilamentConverse\Schemas\Components\Actions\EditMessageAction;
use Dvarilek\FilamentConverse\Schemas\Components\Actions\ReplyToMessageAction;
use Dvarilek\FilamentConverse\Tests\Models\User;
use Filament\Actions\Testing\TestAction;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

use function Pest\Livewire\livewire;

test('is only visible to message author ', function () {
    $owner = User::factory()->create();
    $participant = User::factory()->create();

    $this->actingAs($owner);

    /* @var Conversation $conversation */
    $conversation = app(CreateConversation::class)->handle($owner, $participant);

    /* @var Message $ownerMessage */
    $ownerMessage = $conversation
        ->participations()
        ->firstWhere('participant_id', $owner->getKey())
        ->sendMessage($conversation, [
            'content' => 'test',
        ]);

    /* @var Message $participantMessage */
    $participantMessage = $conversation
        ->participations()
        ->firstWhere('participant_id', $participant->getKey())
        ->sendMessage($conversation, [
            'content' => 'test',
        ]);

    livewire(ConversationManager::class)
        ->assertActionVisible(
            TestAction::make(DeleteMessageAction::getDefaultName())
                ->schemaComponent('conversation_schema.conversation_thread')
                ->arguments([
                    'recordKey' => $ownerMessage->getKey(),
                ]),
        )
        ->assertActionHidden(
            TestAction::make(DeleteMessageAction::getDefaultName())
                ->schemaComponent('conversation_schema.conversation_thread')
                ->arguments([
                    'recordKey' => $participantMessage->getKey(),
                ]),
        );
});

test('can delete a message', function () {
    $owner = User::factory()->create();
    $participant = User::factory()->create();

    $this->actingAs($owner);

    /* @var Conversation $conversation */
    $conversation = app(CreateConversation::class)->handle($owner, $participant);
    /* @var Message $message */
    $message = $conversation->participations()->first()->sendMessage($conversation, [
        'content' => 'message',
    ]);

    livewire(ConversationManager::class)
        ->callAction(
            TestAction::make(DeleteMessageAction::getDefaultName())
                ->schemaComponent('conversation_schema.conversation_thread')
                ->arguments([
                    'recordKey' => $message->getKey(),
                ]),
        );

    expect($conversation->fresh()->messages()->count())->toBe(0);
});

// TODO: maybe check state should be empty

test('deleting a message being replied to cancels reply', function () {
    $owner = User::factory()->create();
    $participant = User::factory()->create();

    $this->actingAs($owner);

    /* @var Conversation $conversation */
    $conversation = app(CreateConversation::class)->handle($owner, $participant);
    $messageKey = $conversation->participations()->first()->sendMessage($conversation, [
        'content' => 'message',
    ])->getKey();

    $livewire = livewire(ConversationManager::class)
        ->callAction(
            TestAction::make(ReplyToMessageAction::getDefaultName())
                ->schemaComponent('conversation_schema.conversation_thread')
                ->arguments([
                    'recordKey' => $messageKey,
                ]),
        )
        ->fillForm([
            'conversation_schema.messageContent' => 'Test message',
            'conversation_schema.attachments' => [
                TemporaryUploadedFile::fake()->create(
                    'test_file_name',
                    100,
                    'application/pdf',
                ),
            ],
        ])
        ->callAction(
            TestAction::make(DeleteMessageAction::getDefaultName())
                ->schemaComponent('conversation_schema.conversation_thread')
                ->arguments([
                    'recordKey' => $messageKey,
                ]),
        )
        ->assertSet('data.conversation_schema.attachments', null)
        ->assertSet('data.conversation_schema.messageContent', null);

    expect($conversation->fresh()->messages()->count())
        ->toBe(0)
        ->and($livewire->instance()->isReplyingToMessage($messageKey))->toBeFalse();
});

test('deleting a message being edited cancels the edit', function () {
    $owner = User::factory()->create();
    $participant = User::factory()->create();

    $this->actingAs($owner);

    /* @var Conversation $conversation */
    $conversation = app(CreateConversation::class)->handle($owner, $participant);
    $messageKey = $conversation->participations()->first()->sendMessage($conversation, [
        'content' => 'message',
    ])->getKey();

    $livewire = livewire(ConversationManager::class)
        ->callAction(
            TestAction::make(EditMessageAction::getDefaultName())
                ->schemaComponent('conversation_schema.conversation_thread')
                ->arguments([
                    'recordKey' => $messageKey,
                ]),
        )
        ->callAction(
            TestAction::make(DeleteMessageAction::getDefaultName())
                ->schemaComponent('conversation_schema.conversation_thread')
                ->arguments([
                    'recordKey' => $messageKey,
                ]),
        )
        ->assertSet('data.conversation_schema.attachments', null)
        ->assertSet('data.conversation_schema.messageContent', null);

    expect($conversation->fresh()->messages()->count())
        ->toBe(0)
        ->and($livewire->instance()->isEditingMessage($messageKey))->toBeFalse();
});
