<?php

declare(strict_types=1);

use Dvarilek\FilamentConverse\Actions\CreateConversation;
use Dvarilek\FilamentConverse\Livewire\ConversationManager;
use Dvarilek\FilamentConverse\Models\Conversation;
use Dvarilek\FilamentConverse\Models\Message;
use Dvarilek\FilamentConverse\Schemas\Components\Actions\CancelTargetMessageAction;
use Dvarilek\FilamentConverse\Schemas\Components\Actions\EditMessageAction;
use Dvarilek\FilamentConverse\Schemas\Components\Actions\ReplyToMessageAction;
use Dvarilek\FilamentConverse\Schemas\Components\ConversationSchema;
use Dvarilek\FilamentConverse\Schemas\Components\ConversationThread;
use Dvarilek\FilamentConverse\Tests\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

use function Pest\Livewire\livewire;

describe('message sending', function () {
    test('can send message', function () {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->actingAs($owner);

        /* @var Conversation $conversation */
        $conversation = app(CreateConversation::class)->handle($owner, $otherUser);

        livewire(ConversationManager::class)
            ->fillForm([
                'conversation_schema.messageContent' => 'Test message',
            ])
            ->callAction(
                TestAction::make('submitMessage')
                    ->schemaComponent('conversation_schema.conversation_thread')
            )
            ->assertHasNoFormErrors()
            ->assertSet('data.conversation_schema.messageContent', null);

        /* @var Collection<int, Message> $messages */
        $messages = $conversation->refresh()->messages;

        expect($messages)
            ->toHaveCount(1)
            ->and($messages->first())
            ->content->toBe('Test message')
            ->attachments->toBe([]);
    });

    test('can send message with attachments', function () {
        $owner = User::factory()->create();
        $participant = User::factory()->create();
        $this->actingAs($owner);

        /* @var Conversation $conversation */
        $conversation = app(CreateConversation::class)->handle($owner, $participant);

        Storage::fake('local');
        $disk = Storage::disk('local');

        livewire(ConversationManager::class)
            ->fillForm([
                'conversation_schema.attachments' => [
                    TemporaryUploadedFile::fake()->create(
                        'file1.pdf',
                        100,
                        'application/pdf',
                    ),
                    TemporaryUploadedFile::fake()->create(
                        'file2.pdf',
                        100,
                        'application/pdf',
                    ),
                ],
            ])
            ->callAction(
                TestAction::make('submitMessage')
                    ->schemaComponent('conversation_schema.conversation_thread')
            )
            ->assertHasNoFormErrors()
            ->assertSet('data.conversation_schema.attachments', null);

        /* @var Collection<int, Message> $messages */
        $messages = $conversation->refresh()->messages;

        expect($messages)
            ->toHaveCount(1)
            ->and($message = $messages->first())
            ->content->toBeNull()
            ->attachments->toHaveCount(2)
            ->attachment_file_names->toBe([
                'file1.pdf',
                'file2.pdf',
            ])
            ->and($disk->exists($message->attachments[0]))->toBeTrue()
            ->and($disk->exists($message->attachments[1]))->toBeTrue();
    });

    test('cannot send empty message', function () {
        $owner = User::factory()->create();
        $participant = User::factory()->create();
        $this->actingAs($owner);

        /* @var Conversation $conversation */
        $conversation = app(CreateConversation::class)->handle($owner, $participant);

        livewire(ConversationManager::class)
            ->callAction(
                TestAction::make('submitMessage')
                    ->schemaComponent('conversation_schema.conversation_thread')
            )
            ->assertHasFormErrors();

        expect($conversation->messages)->count(0);
    });
});

describe('message replying', function () {
    test('can reply to a message', function () {
        $owner = User::factory()->create();
        $participant = User::factory()->create();
        $this->actingAs($owner);

        /* @var Conversation $conversation */
        $conversation = app(CreateConversation::class)->handle($owner, $participant);
        $originalMessageKey = $conversation->participations()->first()->sendMessage($conversation, [
            'content' => 'original message',
        ])->getKey();

        $livewire = livewire(ConversationManager::class)
            ->callAction(
                TestAction::make(ReplyToMessageAction::getDefaultName())
                    ->schemaComponent('conversation_schema.conversation_thread')
                    ->arguments([
                        'recordKey' => $originalMessageKey,
                    ]),
            );

        expect($livewire->instance()->isReplyingToMessage($originalMessageKey))->toBeTrue();

        $livewire
            ->fillForm([
                'conversation_schema.messageContent' => 'Test message',
            ])
            ->callAction(
                TestAction::make('submitMessage')
                    ->schemaComponent('conversation_schema.conversation_thread')
            )
            ->assertHasNoFormErrors();

        expect($livewire->instance()->isReplyingToMessage($originalMessageKey))->toBeFalse();

        /* @var Collection<int, Message> $messages */
        $messages = $conversation->refresh()->messages;

        expect($messages)
            ->toHaveCount(2)
            ->and($messages->firstWhere((new Message)->getKeyName(), '!=', $originalMessageKey))
            ->content->toBe('Test message')
            ->attachments->toBe([])
            ->reply_to_message_id->toBe($originalMessageKey);
    });

    test('can cancel message reply', function () {
        $owner = User::factory()->create();
        $participant = User::factory()->create();
        $this->actingAs($owner);

        /* @var Conversation $conversation */
        $conversation = app(CreateConversation::class)->handle($owner, $participant);
        $originalMessageKey = $conversation->participations()->first()->sendMessage($conversation, [
            'content' => 'original message',
        ])->getKey();

        $livewire = livewire(ConversationManager::class)
            ->callAction(
                TestAction::make(ReplyToMessageAction::getDefaultName())
                    ->schemaComponent('conversation_schema.conversation_thread')
                    ->arguments([
                        'recordKey' => $originalMessageKey,
                    ]),
            )
            ->fillForm([
                'conversation_schema.messageContent' => 'Test message',
            ])
            ->callAction(
                TestAction::make(CancelTargetMessageAction::getDefaultName())
                    ->schemaComponent('conversation_schema.conversation_thread'),
            )
            ->assertSet('data.conversation_schema.attachments', null)
            ->assertSet('data.conversation_schema.messageContent', null);

        expect($livewire->instance())->isReplyingToMessage($originalMessageKey)->toBeFalse();
    });
});

describe('message editing', function () {
    test('edit action is only visible to message author', function () {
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
                TestAction::make(EditMessageAction::getDefaultName())
                    ->schemaComponent('conversation_schema.conversation_thread')
                    ->arguments([
                        'recordKey' => $ownerMessage->getKey(),
                    ]),
            )
            ->assertActionHidden(
                TestAction::make(EditMessageAction::getDefaultName())
                    ->schemaComponent('conversation_schema.conversation_thread')
                    ->arguments([
                        'recordKey' => $participantMessage->getKey(),
                    ]),
            );
    });

    test('can update a message', function () {
        $owner = User::factory()->create();
        $participant = User::factory()->create();
        $this->actingAs($owner);

        /* @var Conversation $conversation */
        $conversation = app(CreateConversation::class)->handle($owner, $participant);
        /* @var Message $originalMessage */
        $originalMessage = $conversation->participations()->first()->sendMessage($conversation, [
            'content' => 'original message',
        ]);
        $originalMessageKey = $originalMessage->getKey();
        $newMessageContent = 'New message content';

        $livewire = livewire(ConversationManager::class)
            ->callAction(
                TestAction::make(EditMessageAction::getDefaultName())
                    ->schemaComponent('conversation_schema.conversation_thread')
                    ->arguments([
                        'recordKey' => $originalMessageKey,
                    ]),
            )
            ->assertSet('data.conversation_schema.messageContent', $originalMessage->content);

        expect($livewire->instance()->isEditingMessage($originalMessageKey))->toBeTrue();

        $livewire
            ->fillForm([
                'conversation_schema.messageContent' => $newMessageContent,
            ])
            ->callAction(
                TestAction::make('submitMessage')
                    ->schemaComponent('conversation_schema.conversation_thread')
            )
            ->assertHasNoFormErrors()
            ->assertSet('data.conversation_schema.messageContent', null);

        expect($livewire->instance()->isEditingMessage($originalMessageKey))->toBeFalse();

        /* @var Collection<int, Message> $messages */
        $messages = $conversation->refresh()->messages;

        expect($messages)
            ->count()->toBe(1)
            ->and($messages->first())
            ->content->toBe($newMessageContent)
            ->attachments->toBe([])
            ->reply_to_message_id->toBeNull();
    });

    test('can update a message with attachments', function () {
        $owner = User::factory()->create();
        $participant = User::factory()->create();
        $this->actingAs($owner);

        /* @var Conversation $conversation */
        $conversation = app(CreateConversation::class)->handle($owner, $participant);

        /* @var Message $originalMessage */
        $originalMessage = $conversation->participations()->first()->sendMessage($conversation, [
            'content' => 'message',
            'attachments' => ['old-file.pdf'],
            'attachment_file_names' => ['old-file.pdf'],
        ]);

        $originalMessageKey = $originalMessage->getKey();

        $livewire = livewire(ConversationManager::class)
            ->callAction(
                TestAction::make(EditMessageAction::getDefaultName())
                    ->schemaComponent('conversation_schema.conversation_thread')
                    ->arguments([
                        'recordKey' => $originalMessageKey,
                    ]),
            )
            ->assertHasNoFormErrors();

        expect($livewire->instance()->isEditingMessage($originalMessageKey))->toBeTrue();

        $livewire
            ->fillForm([
                'conversation_schema.messageContent' => 'message',
                'conversation_schema.attachments' => [
                    TemporaryUploadedFile::fake()->create(
                        'new-file.pdf',
                        100,
                        'application/pdf',
                    ),
                ],
            ])
            ->callAction(
                TestAction::make('submitMessage')
                    ->schemaComponent('conversation_schema.conversation_thread')
            )
            ->assertHasNoFormErrors()
            ->assertSet('data.conversation_schema.messageContent', null)
            ->assertSet('data.conversation_schema.attachments', null);

        expect($livewire->instance()->isEditingMessage($originalMessageKey))->toBeFalse();

        /* @var Message $updatedMessage */
        $updatedMessage = $originalMessage->fresh();

        expect($updatedMessage->attachments)
            ->toHaveCount(2)
            ->and($updatedMessage->attachment_file_names)
            ->toBe([
                'old-file.pdf',
                'new-file.pdf',
            ]);
    });

    test('can remove previously uploaded attachments', function () {
        $owner = User::factory()->create();
        $participant = User::factory()->create();
        $this->actingAs($owner);

        /* @var Conversation $conversation */
        $conversation = app(CreateConversation::class)->handle($owner, $participant);

        Storage::fake('local');
        $disk = Storage::disk('local');

        $attachmentToRemove = 'old-file.pdf';
        $attachmentToKeep = 'old-file2.pdf';
        $disk->put($attachmentToRemove, 'fake PDF content');
        $disk->put($attachmentToKeep, 'fake PDF content 2');

        /* @var Message $originalMessage */
        $originalMessage = $conversation->participations()->first()->sendMessage($conversation, [
            'content' => 'message',
            'attachments' => [$attachmentToRemove, $attachmentToKeep],
            'attachment_file_names' => [$attachmentToRemove, $attachmentToKeep],
        ]);

        $originalMessageKey = $originalMessage->getKey();

        expect($disk->exists($attachmentToRemove))->toBeTrue()
            ->and($disk->exists($attachmentToKeep))->toBeTrue();

        $livewire = livewire(ConversationManager::class)
            ->callAction(
                TestAction::make(EditMessageAction::getDefaultName())
                    ->schemaComponent('conversation_schema.conversation_thread')
                    ->arguments([
                        'recordKey' => $originalMessageKey,
                    ]),
            )
            ->assertHasNoFormErrors();

        expect($livewire->instance()->isEditingMessage($originalMessageKey))->toBeTrue();

        $livewire
            ->call(
                'callSchemaComponentMethod',
                'content.conversation_schema.conversation_thread.attachments',
                'removeUploadedFile',
                [$attachmentToRemove],
            )
            ->callAction(
                TestAction::make('submitMessage')
                    ->schemaComponent('conversation_schema.conversation_thread')
            )
            ->assertHasNoFormErrors()
            ->assertSet('data.conversation_schema.messageContent', null)
            ->assertSet('data.conversation_schema.attachments', null);

        expect($livewire->instance()->isEditingMessage($originalMessageKey))->toBeFalse();

        /* @var Message $updatedMessage */
        $updatedMessage = $originalMessage->fresh();

        expect($updatedMessage->attachments)->toBe([$attachmentToKeep])
            ->and($updatedMessage->attachment_file_names)->toBe([$attachmentToKeep])
            ->and($disk->exists($attachmentToRemove))->toBeFalse()
            ->and($disk->exists($attachmentToKeep))->toBeTrue();
    });

    test('can cancel message editing', function () {
        $owner = User::factory()->create();
        $participant = User::factory()->create();
        $this->actingAs($owner);

        /* @var Conversation $conversation */
        $conversation = app(CreateConversation::class)->handle($owner, $participant);
        $originalMessageKey = $conversation->participations()->first()->sendMessage($conversation, [
            'content' => 'original message',
        ])->getKey();

        $livewire = livewire(ConversationManager::class)
            ->callAction(
                TestAction::make(EditMessageAction::getDefaultName())
                    ->schemaComponent('conversation_schema.conversation_thread')
                    ->arguments([
                        'recordKey' => $originalMessageKey,
                    ]),
            )
            ->fillForm([
                'conversation_schema.messageContent' => 'Test message',
            ])
            ->callAction(
                TestAction::make(CancelTargetMessageAction::getDefaultName())
                    ->schemaComponent('conversation_schema.conversation_thread'),
            )
            ->assertSet('data.conversation_schema.attachments', null)
            ->assertSet('data.conversation_schema.messageContent', null);

        expect($livewire->instance())->isEditingMessage($originalMessageKey)->toBeFalse();
    });

    test('changing from edit to reply clears message input', function () {
        $owner = User::factory()->create();
        $participant = User::factory()->create();
        $this->actingAs($owner);

        /* @var Conversation $conversation */
        $conversation = app(CreateConversation::class)->handle($owner, $participant);
        $originalMessageKey = $conversation->participations()->first()->sendMessage($conversation, [
            'content' => 'original message',
        ])->getKey();

        livewire(ConversationManager::class)
            ->callAction(
                TestAction::make(EditMessageAction::getDefaultName())
                    ->schemaComponent('conversation_schema.conversation_thread')
                    ->arguments([
                        'recordKey' => $originalMessageKey,
                    ]),
            )
            ->callAction(
                TestAction::make(ReplyToMessageAction::getDefaultName())
                    ->schemaComponent('conversation_schema.conversation_thread')
                    ->arguments([
                        'recordKey' => $originalMessageKey,
                    ]),
            )
            ->assertSet('data.conversation_schema.attachments', null)
            ->assertSet('data.conversation_schema.messageContent', null);
    });

    test('does not update the message updated_at when no changes were made', function () {
        $owner = User::factory()->create();
        $participant = User::factory()->create();

        $this->actingAs($owner);

        /** @var Conversation $conversation */
        $conversation = app(CreateConversation::class)->handle($owner, $participant);

        /** @var Message $message */
        $originalMessage = $conversation->participations()->first()->sendMessage($conversation, [
            'content' => 'message',
        ]);

        $originalMessageKey = $originalMessage->getKey();

        $originalUpdatedAt = $originalMessage->fresh()->updated_at;

        $livewire = livewire(ConversationManager::class)
            ->callAction(
                TestAction::make(EditMessageAction::getDefaultName())
                    ->schemaComponent('conversation_schema.conversation_thread')
                    ->arguments([
                        'recordKey' => $originalMessageKey,
                    ]),
                [
                    'messageContent' => 'message',
                ],
            )
            ->assertHasNoFormErrors();

        expect($livewire->instance()->isEditingMessage($originalMessageKey))->toBeTrue();

        $livewire
            ->assertSet('data.conversation_schema.messageContent', 'message')
            ->callAction(
                TestAction::make('submitMessage')
                    ->schemaComponent('conversation_schema.conversation_thread')
            );

        expect($livewire->instance()->isEditingMessage($originalMessageKey))->toBeTrue()
            ->and($originalMessage->fresh()->updated_at->equalTo($originalUpdatedAt))->toBeTrue();
    });
});

describe('unsend messages caching', function () {
    test('can cache unsend messages on conversation change', function () {
        $owner = User::factory()->create();
        $participant = User::factory()->create();
        $this->actingAs($owner);

        /* @var Conversation $firstConversation */
        $firstConversation = app(CreateConversation::class)->handle($owner, $participant);
        /* @var Conversation $secondConversation */
        $secondConversation = app(CreateConversation::class)->handle($owner, $participant);
        /* @var Conversation $thirdConversation */
        $thirdConversation = app(CreateConversation::class)->handle($owner, $participant);

        $firstMessage = 'First conversation draft';
        $secondMessage = 'Second conversation draft';
        $firstFileName = 'first.pdf';
        $secondFileName = 'second.pdf';

        livewire(ConversationManager::class)
            ->call('updateActiveConversation', $firstConversation->getKey())
            ->fillForm([
                'conversation_schema.messageContent' => $firstMessage,
                'conversation_schema.attachments' => [
                    TemporaryUploadedFile::fake()->create(
                        $firstFileName,
                        100,
                        'application/pdf',
                    ),
                ],
            ])
            ->call('updateActiveConversation', $secondConversation->getKey())
            ->fillForm([
                 'conversation_schema.messageContent' => $secondMessage,
                 'conversation_schema.attachments' => [
                    TemporaryUploadedFile::fake()->create(
                        $secondFileName,
                        100,
                        'application/pdf',
                    ),
                 ],
             ])
            ->call('updateActiveConversation', $thirdConversation->getKey())
            ->assertSet('cachedUnsendMessages.data.conversation_schema.' . $firstConversation->getKey() . '.messageContent', $firstMessage)
            ->assertSet(
                'cachedUnsendMessages.data.conversation_schema.' . $firstConversation->getKey() . '.attachments.0',
                static fn (TemporaryUploadedFile $file) => $file->getClientOriginalName() === $firstFileName,
            )
            ->assertSet('cachedUnsendMessages.data.conversation_schema.' . $secondConversation->getKey() . '.messageContent', $secondMessage)
            ->assertSet(
                'cachedUnsendMessages.data.conversation_schema.' . $secondConversation->getKey() . '.attachments.0',
                static fn (TemporaryUploadedFile $file) => $file->getClientOriginalName() === $secondFileName,
            )
            ->call('updateActiveConversation', $firstConversation->getKey())
            ->assertSet('data.conversation_schema.messageContent', $firstMessage)
            ->assertSet(
                'data.conversation_schema.attachments.0',
                static fn (TemporaryUploadedFile $file) => $file->getClientOriginalName() === $firstFileName,
            )
            ->call('updateActiveConversation', $secondConversation->getKey())
            ->assertSet('data.conversation_schema.messageContent', $secondMessage)
            ->assertSet(
                'data.conversation_schema.attachments.0',
                static fn (TemporaryUploadedFile $file) => $file->getClientOriginalName() === $secondFileName,
            );
    });

    test('unsend messages are not cached when toggled', function () {
        $owner = User::factory()->create();
        $participant = User::factory()->create();
        $this->actingAs($owner);

        /* @var Conversation $firstConversation */
        $firstConversation = app(CreateConversation::class)->handle($owner, $participant);
        /* @var Conversation $secondConversation */
        $secondConversation = app(CreateConversation::class)->handle($owner, $participant);

        livewire(ConversationManager::class, [
            'conversationSchemaConfiguration' => UnsendMessagesCachingConfiguration::class,
        ])
            ->call('updateActiveConversation', $firstConversation->getKey())
            ->fillForm([
                'conversation_schema.messageContent' => 'Test message',
            ])
            ->call('updateActiveConversation', $secondConversation->getKey())
            ->assertSet('cachedUnsendMessages.data.conversation_schema.' . $firstConversation->getKey() . '.messageContent', null)
            ->assertSet('cachedUnsendMessages.data.conversation_schema.' . $firstConversation->getKey() . '.attachments.0', null)
            ->assertSet('data.conversation_schema.messageContent', null)
            ->assertSet('data.conversation_schema.attachments', null);
    });

    test('sending a message resets cached unsend messages', function () {
        $owner = User::factory()->create();
        $participant = User::factory()->create();
        $this->actingAs($owner);

        /* @var Conversation $firstConversation */
        $firstConversation = app(CreateConversation::class)->handle($owner, $participant);
        /* @var Conversation $secondConversation */
        $secondConversation = app(CreateConversation::class)->handle($owner, $participant);

        $firstMessage = 'First conversation draft';
        $secondMessage = 'Second conversation draft';
        $firstFileName = 'first.pdf';
        $secondFileName = 'second.pdf';

        livewire(ConversationManager::class)
            ->call('updateActiveConversation', $firstConversation->getKey())
            ->fillForm([
                'conversation_schema.messageContent' => $firstMessage,
                'conversation_schema.attachments' => [
                    TemporaryUploadedFile::fake()->create(
                        $firstFileName,
                        100,
                        'application/pdf',
                    ),
                ],
            ])
            ->call('updateActiveConversation', $secondConversation->getKey())
            ->fillForm([
                'conversation_schema.messageContent' => $secondMessage,
                'conversation_schema.attachments' => [
                    TemporaryUploadedFile::fake()->create(
                        $secondFileName,
                        100,
                        'application/pdf',
                    ),
                ],
            ])
            ->call('updateActiveConversation', $firstConversation->getKey())
            ->callAction(
                TestAction::make('submitMessage')
                    ->schemaComponent('conversation_schema.conversation_thread')
            )
            ->assertHasNoFormErrors()
            ->assertSet('cachedUnsendMessages.data.conversation_schema.' . $firstConversation->getKey() . '.messageContent', null)
            ->assertSet('cachedUnsendMessages.data.conversation_schema.' . $firstConversation->getKey() . '.attachments.0', null);

        $messages = $firstConversation->messages;

        expect($messages)
            ->toHaveCount(1)
            ->and($messages->first())
            ->content->toBe($firstMessage)
            ->attachment_file_names->toBe([$firstFileName]);
    });

    test('caching does not happen when replying to message', function () {
        $owner = User::factory()->create();
        $participant = User::factory()->create();
        $this->actingAs($owner);

        /* @var Conversation $firstConversation */
        $firstConversation = app(CreateConversation::class)->handle($owner, $participant);
        /* @var Conversation $secondConversation */
        $secondConversation = app(CreateConversation::class)->handle($owner, $participant);

        livewire(ConversationManager::class)
            ->call('updateActiveConversation', $firstConversation->getKey())
            ->callAction(
                TestAction::make(ReplyToMessageAction::getDefaultName())
                    ->schemaComponent('conversation_schema.conversation_thread')
                    ->arguments([
                        'recordKey' => $firstConversation->participations()->first()->sendMessage($firstConversation, [
                            'content' => 'Message',
                        ])->getKey(),
                    ]),
            )
            ->fillForm([
                'conversation_schema.messageContent' => 'Reply',
            ])
            ->call('updateActiveConversation', $secondConversation->getKey())
            ->assertSet('cachedUnsendMessages.data.conversation_schema.' . $firstConversation->getKey() . '.messageContent', null)
            ->assertSet('cachedUnsendMessages.data.conversation_schema.' . $firstConversation->getKey() . '.attachments.0', null);
    });

    test('caching does not happen when editing a message', function () {
        $owner = User::factory()->create();
        $participant = User::factory()->create();
        $this->actingAs($owner);

        /* @var Conversation $firstConversation */
        $firstConversation = app(CreateConversation::class)->handle($owner, $participant);
        /* @var Conversation $secondConversation */
        $secondConversation = app(CreateConversation::class)->handle($owner, $participant);

        livewire(ConversationManager::class)
            ->call('updateActiveConversation', $firstConversation->getKey())
            ->callAction(
                TestAction::make(EditMessageAction::getDefaultName())
                    ->schemaComponent('conversation_schema.conversation_thread')
                    ->arguments([
                        'recordKey' => $firstConversation->participations()->first()->sendMessage($firstConversation, [
                            'content' => 'Message',
                        ])->getKey(),
                    ]),
            )
            ->fillForm([
                'conversation_schema.messageContent' => 'new message',
            ])
            ->call('updateActiveConversation', $secondConversation->getKey())
            ->assertSet('cachedUnsendMessages.data.conversation_schema.' . $firstConversation->getKey() . '.messageContent', null)
            ->assertSet('cachedUnsendMessages.data.conversation_schema.' . $firstConversation->getKey() . '.attachments.0', null);
    });
});

class UnsendMessagesCachingConfiguration
{
    public static function configure(ConversationSchema $schema): ConversationSchema
    {
        return $schema
            ->conversationThread(
                static fn (ConversationThread $conversationThread) => $conversationThread
                    ->cacheUnsendMessagesOnConversationChange(false)
            );
    }
}
