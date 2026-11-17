<?php

declare(strict_types=1);

namespace Dvarilek\FilamentConverse\Schemas\Components\Actions;

use Dvarilek\FilamentConverse\Livewire\ConversationManager;
use Dvarilek\FilamentConverse\Livewire\Enums\MessageActionType;
use Dvarilek\FilamentConverse\Models\Conversation;
use Dvarilek\FilamentConverse\Models\Message;
use Filament\Actions\Action;
use Filament\Support\Enums\IconSize;
use Filament\Support\Icons\Heroicon;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class SubmitMessageAction extends Action
{
    public static function getDefaultName(): string
    {
        return 'submitMessage';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(static fn (ConversationManager $livewire): string => match (true) {
            $livewire->targetMessageKey && $livewire->targetMessageActionType === MessageActionType::REPLY => __(
                'filament-converse::conversation-thread.message-input.actions.submit.reply-to-message-label'
            ),
            $livewire->targetMessageKey && $livewire->targetMessageActionType === MessageActionType::EDIT => __(
                'filament-converse::conversation-thread.message-input.actions.submit.edit-message-label'
            ),
            default => __('filament-converse::conversation-thread.message-input.actions.submit.send-message-label')
        });

        $this->icon(
            static fn (ConversationManager $livewire): Heroicon => $livewire->targetMessageKey && $livewire->targetMessageActionType === MessageActionType::EDIT
                ? Heroicon::Pencil
                : Heroicon::PaperAirplane
        );

        $this->color('primary');

        $this->iconSize(IconSize::Large);

        $this->iconButton();

        $this->keyBindings(['enter']);

        $this->action(static function (ConversationManager $livewire, SubmitMessageAction $action, Conversation $activeConversation): void {
            $targetMessageActionType = $livewire->targetMessageActionType;

            if ($targetMessageActionType && ! $livewire->targetMessageKey) {
                $action->failure();

                return;
            }

            /* @var array $data */
            $data = $livewire->content->getState()['conversation_schema'] ?? [];
            $messageContent = $data['messageContent'] ?? null;
            $uploadedAttachments = $data['attachments'] ?? [];

            if (blank($messageContent) && blank($uploadedAttachments)) {
                $action->failure();

                return;
            }

            $attachments = $attachmentFileNames = [];

            foreach ($uploadedAttachments as $storedFileName => $attachment) {
                $attachments[] = $storedFileName;
                $attachmentFileNames[] = $attachment instanceof TemporaryUploadedFile ? $attachment->getClientOriginalName() : $attachment;
            }

            $conversationThread = $livewire->getConversationSchema()->getConversationThread();

            /** @var bool | Message | null $result */
            $result = match ($targetMessageActionType) {
                MessageActionType::REPLY => $conversationThread->replyToMessage($data, $attachments, $attachmentFileNames, $messageContent),
                MessageActionType::EDIT => $conversationThread->updateMessage($data, $attachments, $attachmentFileNames, $messageContent),
                default => $conversationThread->sendMessage($data, $attachments, $attachmentFileNames, $messageContent)
            };

            if (! $result) {
                $action->failure();

                return;
            }

            if ($livewire->hasNoTargetMessageAction() && $conversationThread->shouldCacheUnsendMessagesOnConversationChange()) {
                $statePath = $conversationThread->getStatePath();

                data_set($livewire->cachedUnsendMessages, $statePath . '.' . $activeConversation->getKey(), null);
            }

            $livewire->cancelTargetMessageAction();
            $livewire->content->fill();
            $action->success();
        });
    }

    /**
     * @return array<mixed>
     */
    protected function resolveDefaultClosureDependencyForEvaluationByName(string $parameterName): array
    {
        return match ($parameterName) {
            'conversation',
            'activeConversation' => [$this->getLivewire()->getActiveConversation()],
            'message' => [$this->getRecord()],
            default => parent::resolveDefaultClosureDependencyForEvaluationByName($parameterName),
        };
    }

    /**
     * @return array<mixed>
     */
    protected function resolveDefaultClosureDependencyForEvaluationByType(string $parameterType): array
    {
        return match ($parameterType) {
            Conversation::class => [$this->getLivewire()->getActiveConversation()],
            Message::class => [$this->getRecord()],
            default => parent::resolveDefaultClosureDependencyForEvaluationByType($parameterType),
        };
    }
}
