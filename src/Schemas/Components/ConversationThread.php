<?php

declare(strict_types=1);

namespace Dvarilek\FilamentConverse\Schemas\Components;

use Closure;
use Dvarilek\FilamentConverse\FilamentConverseServiceProvider;
use Dvarilek\FilamentConverse\Livewire\ConversationManager;
use Dvarilek\FilamentConverse\Livewire\Enums\MessageActionType;
use Dvarilek\FilamentConverse\Models\Collections\ConversationParticipationCollection;
use Dvarilek\FilamentConverse\Models\Conversation;
use Dvarilek\FilamentConverse\Models\ConversationParticipation;
use Dvarilek\FilamentConverse\Models\Message;
use Dvarilek\FilamentConverse\Schemas\Components\Actions\CancelTargetMessageAction;
use Dvarilek\FilamentConverse\Schemas\Components\Actions\CopyMessageToClipboardAction;
use Dvarilek\FilamentConverse\Schemas\Components\Actions\DeleteMessageAction;
use Dvarilek\FilamentConverse\Schemas\Components\Actions\EditMessageAction;
use Dvarilek\FilamentConverse\Schemas\Components\Actions\ManageConversationAction;
use Dvarilek\FilamentConverse\Schemas\Components\Actions\SubmitMessageAction;
use Dvarilek\FilamentConverse\Schemas\Components\Actions\UploadAttachmentAction;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Concerns\HasKey;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\FusedGroup;
use Filament\Schemas\Components\Text;
use Filament\Support\Components\Attributes\ExposedLivewireMethod;
use Filament\Support\Concerns\HasExtraAttributes;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use League\Flysystem\UnableToCheckFileExistence;

class ConversationThread extends Component
{
    use Concerns\BelongsToConversationSchema;
    use Concerns\CanReplyToMessage;
    use Concerns\HasEmptyState;
    use Concerns\HasExtraMessageAttributes;
    use Concerns\HasFileAttachments;
    use Concerns\HasReadReceipts;
    use Concerns\HasTypingIndicator;
    use HasExtraAttributes;
    use HasKey;

    const HEADER_ACTIONS_KEY = 'header_actions';

    const MESSAGE_ACTIONS_KEY = 'message_actions';

    /**
     * @var view-string
     */
    protected string $view = 'filament-converse::conversation-thread';

    protected int | Closure | null $defaultLoadedMessagesCount = 15;

    protected int | Closure | null $messagesLoadedPerPage = 15;

    protected ?Closure $getMessageAuthorNameUsing = null;

    protected ?Closure $getMessageAuthorAvatarUsing = null;

    protected ?Closure $getMessageTimestampUsing = null;

    protected ?Closure $getMessageContentUsing = null;

    protected string | Htmlable | Closure | null $messageDividerContent = null;

    protected bool | Closure | null $shouldShowNewMessagesDivider = null;

    protected ?Closure $getNewMessagesDividerContentUsing = null;

    /**
     * @var string | array<string> | Closure | null
     */
    protected string | array | Closure | null $newMessagesDividerColor = 'primary';

    /**
     * @var string | array<string> | Closure | null
     */
    protected string | array | Closure | null $messageColor = null;

    /**
     * @var array<Action | ActionGroup> | ActionGroup | Closure
     */
    protected array | Closure | null $headerActions = [];

    /**
     * @var array<Action | ActionGroup> | ActionGroup | Closure
     */
    protected array | Closure | null $messageActions = [];

    protected int | Closure | null $autoScrollOnForeignMessagesThreshold = 300;

    protected string | Closure | null $fileAttachmentsDiskName = null;

    protected string | Closure | null $fileAttachmentsVisibility = null;

    protected ?Closure $getFileAttachmentUrlUsing = null;

    protected ?Closure $modifyMessagesQueryUsing = null;

    protected ?Closure $modifyUploadAttachmentActionUsing = null;

    protected ?Closure $modifyManageConversationActionUsing = null;

    protected ?Closure $getMessageActionsTimestampUsing = null;

    protected ?Closure $modifyCopyMessageToClipboardActionUsing = null;

    protected ?Closure $modifyEditMessageActionUsing = null;

    protected ?Closure $modifyDeleteMessageActionUsing = null;

    protected ?Closure $modifyAttachmentAreaComponentUsing = null;

    protected ?Closure $modifyTextareaComponentUsing = null;

    protected ?Closure $getTargetMessageActionBannerTextUsing = null;

    protected ?Closure $modifyTargetMessageActionTextComponentUsing = null;

    protected ?Closure $modifyTargetMessageActionCancelActionUsing = null;

    protected ?Closure $sendMessageUsing = null;

    protected ?Closure $updateMessageUsing = null;

    protected ?Closure $modifySubmitMessageActionUsing = null;

    protected bool | Closure $canSendMessage = true;

    protected bool | Closure $canUpdateMessage = true;

    protected bool | Closure $canDeleteMessage = true;

    protected bool | Closure $persistsActiveConversationInSession = false;

    protected bool | Closure $shouldCacheUnsendMessagesOnConversationChange = true;

    protected ?Closure $modifyMessageImageAttachmentsLightboxJsUsing = null;

    public static function make(): static
    {
        $static = app(static::class);
        $static->configure();

        return $static;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->key('conversation_thread');

        $this->emptyStateHeading(__('filament-converse::conversation-thread.empty-state.heading'));

        $this->model(static fn (ConversationManager $livewire) => $livewire->getActiveConversation());

        // TODO: Lightbox for image attachments
        // TODO: Add option to download file attachments <- attachmentActions/in lightbox
        // TODO: Show message edited indicator, message history
        // TODO: Participants joined_at and left_at indicators in thread
        // TODO: Refactor last_read_at

        $this->headerActions(static fn (ConversationThread $component) => [
            $component->getManageConversationAction(),
        ]);

        $this->schema(static fn (ConversationThread $component) => [
            FusedGroup::make([
                $component->getTargetMessageActionBanner(),
                $component->getAttachmentAreaComponent(),
                $component->getTextareaComponent(),
                Actions::make([
                    $component->getUploadAttachmentAction(),
                    $component->getSubmitMessageAction(),
                ])
                    ->alignBetween(),
            ])
                ->extraAttributes([
                    'class' => 'fi-converse-conversation-thread-message-input',
                ]),
        ]);

        $this->messageActions(
            static fn (ConversationThread $component) => ActionGroup::make([
                Action::make('messageTimestamp') // Easiest way to just show the timestamp
                    ->label(static fn (ConversationThread $component, Message $message) => $component->getMessageActionsTimestamp($message))
                    ->disabled(),
                ActionGroup::make([
                    $component->getCopyMessageToClipboardAction(),
                    $component->getEditMessageAction(),
                    $component->getReplyToMessageAction(),
                    $component->getDeleteMessageAction(),
                ])
                    ->dropdown(false),
            ])
        );

        $this->childComponents(
            static fn (ConversationThread $component): array => $component->getHeaderActions(),
            static::HEADER_ACTIONS_KEY
        );

        $this->childComponents(
            static fn (ConversationThread $component): array => $component->getMessageActions(),
            static::MESSAGE_ACTIONS_KEY
        );

        $this->getMessageContentUsing(static function (Message $message): ?string {
            return $message->content;
        });

        $this->getMessageActionsTimestampUsing(static function (Message $message): string {
            return $message->created_at->isoFormat('L LT');
        });

        $this->sendMessageUsing(static function (ConversationManager $livewire, ConversationThread $component, array $attachments, array $attachmentFileNames, ?string $messageContent): ?Message {
            if (! $component->isAuthorizedToSendMessage()) {
                return null;
            }

            return $livewire->getActiveConversationAuthenticatedUserParticipation()->sendMessage($livewire->getActiveConversation(), [
                'content' => $messageContent,
                'attachments' => $attachments,
                'attachment_file_names' => $attachmentFileNames,
            ]);
        });

        $this->replyToMessageUsing(static function (ConversationManager $livewire, ConversationThread $component, array $attachments, array $attachmentFileNames, ?string $messageContent): ?Message {
            $targetMessageKey = $livewire->targetMessageKey;

            if (! $targetMessageKey || $livewire->targetMessageActionType !== MessageActionType::REPLY) {
                return null;
            }

            /* @var ?Message $targetMessage */
            $targetMessage = $component->getMessagesQuery(false)->find($targetMessageKey);

            if (! $targetMessage || ! $component->isAuthorizedToReplyToMessage($targetMessage)) {
                return null;
            }

            return $livewire->getActiveConversationAuthenticatedUserParticipation()->sendMessage($livewire->getActiveConversation(), [
                'content' => $messageContent,
                'attachments' => $attachments,
                'attachment_file_names' => $attachmentFileNames,
                'reply_to_message_id' => $targetMessageKey,
            ]);
        });

        $this->updateMessageUsing(static function (ConversationManager $livewire, ConversationThread $component, array $attachments, array $attachmentFileNames, ?string $messageContent): bool {
            $targetMessageKey = $livewire->targetMessageKey;

            if (! $targetMessageKey || $livewire->targetMessageActionType !== MessageActionType::EDIT) {
                return false;
            }

            /* @var ?Message $targetMessage */
            $targetMessage = $component->getMessagesQuery(false)->find($targetMessageKey);

            if (! $targetMessage || ! $component->isAuthorizedToUpdateMessage($targetMessage)) {
                return false;
            }

            if (
                $targetMessage->content === $messageContent
                && $targetMessage->attachments === $attachments
                && $targetMessage->attachment_file_names === $attachmentFileNames
            ) {
                return false;
            }

            return $targetMessage->updateMessage($livewire->getActiveConversation(), [
                'content' => $messageContent,
                'attachments' => $attachments,
                'attachment_file_names' => $attachmentFileNames,
            ]);
        });

        $this->canUpdateMessage(
            static fn (ConversationManager $livewire, ?Message $message): bool => $message?->author_id === $livewire->getActiveConversationAuthenticatedUserParticipation()->getKey()
        );

        $this->canDeleteMessage(
            static fn (ConversationManager $livewire, ?Message $message): bool => $message?->author_id === $livewire->getActiveConversationAuthenticatedUserParticipation()->getKey()
        );

        $this->getTargetMessageActionBannerTextUsing(static function (ConversationManager $livewire, ConversationThread $component): string | Htmlstring | null {
            $targetMessageActionType = $livewire->targetMessageActionType;

            if ($livewire->hasNoTargetMessageAction() || ! $targetMessageActionType) {
                return null;
            }

            /* @var ?Message $message */
            $message = $component->getMessagesQuery(false)->find($livewire->targetMessageKey);

            if (! $message) {
                return null;
            }

            if ($targetMessageActionType === MessageActionType::EDIT) {
                return __('filament-converse::conversation-thread.message-input.editing-message-text');
            }

            $name = $message->author->participant->getAttributeValue(
                FilamentConverseServiceProvider::getFilamentConverseUserModel()::getFilamentNameAttribute()
            );

            return new HtmlString(__(
                'filament-converse::conversation-thread.message-input.reply-to-message-text',
                [
                    'name' => '<span class="fi-converse-reply-to-message-author-name">' . e($name) . '</span>',
                ],
            ));
        });

        $this->getRepliedToMessageAuthorNameUsing(static function (Authenticatable $messageAuthor): ?string {
            return $messageAuthor->getAttributeValue(FilamentConverseServiceProvider::getFilamentConverseUserModel()::getFilamentNameAttribute());
        });

        $this->getRepliedToMessageAuthorAvatarUsing(static function (Authenticatable $messageAuthor): ?string {
            return filament()->getUserAvatarUrl($messageAuthor);
        });

        $this->getRepliedToMessageContentUsing(static function (Message $message): string | Htmlable | null {
            $hasContent = filled($message->content);
            $hasAttachments = filled($message->attachments);

            if (! $hasContent && ! $hasAttachments) {
                return null;
            }

            return $hasContent ? $message->content : __('filament-converse::conversation-thread.replied-to-message.only-attachments');
        });

        $this->getRepliedToMessageToolbarUsing(__('filament-converse::conversation-thread.replied-to-message.toolbar'));

        $this->messenger();

        $this->showNewMessagesDivider(static function (Message $message, Collection $unreadMessages, Collection $messages, ConversationManager $livewire): bool {
            if (collect($livewire->messageChangesDuringConversationSession)->contains('createdByAuthenticatedUser', true)) {
                return false;
            }

            if (! $livewire->oldestNewMessageKey) {
                $authenticatedUserKey = $livewire->getActiveConversationAuthenticatedUserParticipation()->getKey();
                $livewire->oldestNewMessageKey = $unreadMessages->first(static fn (Message $message) => $authenticatedUserKey !== $message->author_id)?->getKey();
            }

            return $livewire->oldestNewMessageKey === $message->getKey();
        });

        $this->getNewMessagesDividerContentUsing(static function (Message $message, Collection $messages, ConversationManager $livewire): ?string {
            if ($livewire->oldestNewMessageKey !== $message->getKey()) {
                return null;
            }

            $newMessagesCount = $messages
                ->filter(static fn (Message $msg) => $message->created_at->lte($msg->created_at))
                ->count();

            return trans_choice('filament-converse::conversation-thread.new-messages-divider-content.label', $newMessagesCount, [
                'count' => $newMessagesCount,
            ]);
        });

        $this->messageColor(static function (Authenticatable $messageAuthor): string {
            return $messageAuthor->getKey() === auth()->id() ? 'primary' : 'gray';
        });

        $this->shortenedReadReceiptMessage(static function (Conversation $conversation, Message $message, ConversationParticipationCollection $readByParticipationsAsLastMessage): ?string {
            $userNameAttribute = FilamentConverseServiceProvider::getFilamentConverseUserModel()::getFilamentNameAttribute();

            $otherParticipantNames = $readByParticipationsAsLastMessage
                ->other()
                ->reject(static fn (ConversationParticipation $participation) => $participation->getKey() === $message->author_id)
                ->pluck('participant.' . $userNameAttribute);

            $readByOtherParticipationsCount = $otherParticipantNames->count();

            return match (true) {
                $readByOtherParticipationsCount === 0 => null,
                $readByOtherParticipationsCount === 1 => $conversation->participations->count() === 2
                    ? __('filament-converse::conversation-thread.read-receipt.seen')
                    : __('filament-converse::conversation-thread.read-receipt.seen-by-one', [
                        'name' => $otherParticipantNames->first(),
                    ]),
                $readByOtherParticipationsCount === 2 => __('filament-converse::conversation-thread.read-receipt.seen-by-two', [
                    'firstName' => $otherParticipantNames->get(0),
                    'secondName' => $otherParticipantNames->get(1),
                ]),
                $readByOtherParticipationsCount === 3 => __('filament-converse::conversation-thread.read-receipt.seen-by-three', [
                    'firstName' => $otherParticipantNames->get(0),
                    'secondName' => $otherParticipantNames->get(1),
                    'thirdName' => $otherParticipantNames->get(2),
                ]),
                $readByParticipationsAsLastMessage->count() === $conversation->participations->count() => __('filament-converse::conversation-thread.read-receipt.seen-by-everyone'),
                default => __('filament-converse::conversation-thread.read-receipt.seen-by-many-shortened', [
                    'firstName' => $otherParticipantNames->get(0),
                    'secondName' => $otherParticipantNames->get(1),
                    'thirdName' => $otherParticipantNames->get(2),
                    'othersCount' => $readByOtherParticipationsCount - 3,
                ])
            };
        });

        $this->showFullReadReceiptMessage(static function (Conversation $conversation, Message $message, Collection $readByParticipationsAsLastMessage): bool {
            $otherReadByParticipations = $readByParticipationsAsLastMessage
                ->other()
                ->reject(static fn (ConversationParticipation $participation) => $participation->getKey() === $message->author_id);

            return $otherReadByParticipations->count() > 4;
        });

        $this->fullReadReceiptMessage(static function (Conversation $conversation, Message $message, Collection $readByParticipationsAsLastMessage): ?string {
            $userNameAttribute = FilamentConverseServiceProvider::getFilamentConverseUserModel()::getFilamentNameAttribute();

            $otherParticipantNames = $readByParticipationsAsLastMessage
                ->other()
                ->reject(static fn (ConversationParticipation $participation) => $participation->getKey() === $message->author_id)
                ->pluck('participant.' . $userNameAttribute);

            $readByOtherParticipationsCount = $otherParticipantNames->count();

            return match (true) {
                $readByOtherParticipationsCount === 0 => null,
                $readByOtherParticipationsCount === 1 => $conversation->participations->count() === 2
                    ? __('filament-converse::conversation-thread.read-receipt.seen')
                    : __('filament-converse::conversation-thread.read-receipt.seen-by-one', [
                        'name' => $otherParticipantNames->first(),
                    ]),
                $readByParticipationsAsLastMessage->count() === $conversation->participations->count() => __('filament-converse::conversation-thread.read-receipt.seen-by-everyone'),
                default => __('filament-converse::conversation-thread.read-receipt.seen-by-many-full', [
                    'names' => $otherParticipantNames->slice(0, -1)->join(', '),
                    'lastName' => $otherParticipantNames->last(),
                ]),
            };
        });

        $this->fileAttachmentIcon(function (string $attachmentMimeType): Heroicon {
            return match ($attachmentMimeType) {
                'image/png',
                'image/jpeg' => Heroicon::OutlinedPhoto,
                'audio/mpeg' => Heroicon::OutlinedSpeakerWave,
                'video/mp4',
                'video/mpeg' => Heroicon::OutlinedVideoCamera,
                'application/pdf',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => Heroicon::OutlinedDocumentText,
                'text/csv',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => Heroicon::OutlinedDocumentCurrencyEuro,
                default => Heroicon::OutlinedDocumentText,
            };
        });

        $this->fileAttachmentIconColor(static function (string $attachmentMimeType): string {
            return match ($attachmentMimeType) {
                'application/pdf', => 'danger',
                'text/csv',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'success',
                default => 'primary',
            };
        });

        $this->fileAttachmentMimeTypeBadgeLabel(static function (string $attachmentMimeType): ?string {
            return match ($attachmentMimeType) {
                'image/png',
                'image/jpeg' => __('filament-converse::conversation-thread.attachments.mime-type.image'),
                'audio/mpeg' => __('filament-converse::conversation-thread.attachments.mime-type.audio'),
                'video/mp4',
                'video/mpeg' => __('filament-converse::conversation-thread.attachments.mime-type.video'),
                'application/pdf' => __('filament-converse::conversation-thread.attachments.mime-type.pdf'),
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => __('filament-converse::conversation-thread.attachments.mime-type.document'),
                'text/csv',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => __('filament-converse::conversation-thread.attachments.mime-type.spreadsheet'),
                default => null,
            };
        });
    }

    public function classic(): static
    {
        $this->getMessageAuthorNameUsing(static function (Authenticatable $messageAuthor): ?string {
            return $messageAuthor->getKey() !== auth()->id() ? $messageAuthor->getAttributeValue($messageAuthor::getFilamentNameAttribute()) : null;
        });

        $this->getMessageAuthorAvatarUsing(static function (Authenticatable $messageAuthor): ?string {
            return $messageAuthor->getKey() !== auth()->id() ? filament()->getUserAvatarUrl($messageAuthor) : null;
        });

        $this->getMessageTimestampUsing(static function (Message $message): string {
            $timestamp = $message->created_at;

            return match (true) {
                ! $timestamp->isCurrentYear() => $timestamp->isoFormat('L LT'),
                $timestamp->isToday() => $timestamp->isoFormat('LT'),
                default => $timestamp->isoFormat('D.M LT'),
            };
        });

        $this->messageDividerContent(static function (Message $message, Collection $messages): ?string {
            $currentMessageIndex = $messages->search(static fn (Message $msg) => $msg->getKey() === $message->getKey());

            if ($currentMessageIndex === false) {
                return null;
            }
            /* @var ?Message $nextMessage */
            $nextMessage = $messages->get($currentMessageIndex + 1);
            $currentMessageTimestamp = $message->created_at;

            if ($nextMessage && $currentMessageTimestamp->isSameDay($nextMessage->created_at)) {
                return null;
            }

            return match (true) {
                $currentMessageTimestamp->isToday() => __('filament-converse::conversation-thread.message-divider-content.today'),
                $currentMessageTimestamp->isYesterday() => __('filament-converse::conversation-thread.message-divider-content.yesterday'),
                $currentMessageTimestamp->isCurrentWeek() => $currentMessageTimestamp->isoFormat('dddd'),
                $currentMessageTimestamp->isCurrentYear() => $currentMessageTimestamp->isoFormat('D MMMM'),
                default => $currentMessageTimestamp->isoFormat('L'),
            };
        });

        return $this;
    }

    public function messenger(): static
    {
        $this->getMessageAuthorNameUsing(static function (Conversation $conversation, Message $message, Authenticatable $messageAuthor, Collection $messages): ?string {
            if ($messageAuthor->getKey() === auth()->id()) {
                return null;
            }

            $currentMessageIndex = $messages->search(static fn (Message $msg) => $msg->getKey() === $message->getKey());

            if ($currentMessageIndex === false) {
                return null;
            }

            /* @var ?Message $nextMessage */
            $nextMessage = $messages->get($currentMessageIndex + 1);

            if ($nextMessage && $conversation->participations->firstWhere((new ConversationParticipation)->getKeyName(), $nextMessage->author_id)->participant_id === $messageAuthor->getKey()) {
                return null;
            }

            return $messageAuthor->getAttributeValue($messageAuthor::getFilamentNameAttribute());
        });

        $this->getMessageAuthorAvatarUsing(static function (Conversation $conversation, Message $message, Authenticatable $messageAuthor, Collection $messages): string | Htmlable | null {
            if ($messageAuthor->getKey() === auth()->id()) {
                return null;
            }

            $currentMessageIndex = $messages->search(static fn (Message $msg) => $msg->getKey() === $message->getKey());

            if ($currentMessageIndex === false) {
                return null;
            }

            /* @var ?Message $previousMessage */
            $previousMessage = $messages->get($currentMessageIndex - 1);

            if ($previousMessage && $conversation->participations->firstWhere((new ConversationParticipation)->getKeyName(), $previousMessage->author_id)->participant_id === $messageAuthor->getKey()) {
                return new HtmlString("<div style='width: 32px' content: ''></div>");
            }

            return filament()->getUserAvatarUrl($messageAuthor);
        });

        $this->getMessageTimestampUsing();

        $this->messageDividerContent(static function (Message $message, Collection $messages): ?string {
            $currentMessageIndex = $messages->search(static fn (Message $msg) => $msg->getKey() === $message->getKey());

            if ($currentMessageIndex === false) {
                return null;
            }
            /* @var ?Message $nextMessage */
            $nextMessage = $messages->get($currentMessageIndex + 1);
            $currentMessageTimestamp = $message->created_at;

            if ($nextMessage && $nextMessage->created_at->diffInMinutes($currentMessageTimestamp) <= 7) {
                return null;
            }

            return match (true) {
                ! $currentMessageTimestamp->isCurrentYear() => $currentMessageTimestamp->isoFormat('L LT'),
                $currentMessageTimestamp->isCurrentWeek() && ! $currentMessageTimestamp->isToday() => $currentMessageTimestamp->isoFormat('ddd LT'),
                ! $currentMessageTimestamp->isToday() => $currentMessageTimestamp->isoFormat('D MMMM LT'),
                default => $currentMessageTimestamp->isoFormat('LT'),
            };
        });

        return $this;
    }

    public function defaultLoadedMessagesCount(int | Closure | null $count): static
    {
        $this->defaultLoadedMessagesCount = $count;

        return $this;
    }

    public function messagesLoadedPerPage(int | Closure | null $count): static
    {
        $this->messagesLoadedPerPage = $count;

        return $this;
    }

    public function getMessageAuthorNameUsing(?Closure $callback = null): static
    {
        $this->getMessageAuthorNameUsing = $callback;

        return $this;
    }

    public function getMessageAuthorAvatarUsing(?Closure $callback = null): static
    {
        $this->getMessageAuthorAvatarUsing = $callback;

        return $this;
    }

    public function getMessageTimestampUsing(?Closure $callback = null): static
    {
        $this->getMessageTimestampUsing = $callback;

        return $this;
    }

    public function getMessageContentUsing(?Closure $callback = null): static
    {
        $this->getMessageContentUsing = $callback;

        return $this;
    }

    public function messageDividerContent(string | Htmlable | Closure | null $content): static
    {
        $this->messageDividerContent = $content;

        return $this;
    }

    public function showNewMessagesDivider(bool | Closure | null $condition): static
    {
        $this->shouldShowNewMessagesDivider = $condition;

        return $this;
    }

    public function getNewMessagesDividerContentUsing(?Closure $callback = null): static
    {
        $this->getNewMessagesDividerContentUsing = $callback;

        return $this;
    }

    /**
     * @param  string | array<string> | Closure | null  $color
     */
    public function newMessagesDividerColor(string | array | Closure | null $color): static
    {
        $this->newMessagesDividerColor = $color;

        return $this;
    }

    /**
     * @param  string | array<string> | Closure | null  $color
     */
    public function messageColor(string | array | Closure | null $color = null): static
    {
        $this->messageColor = $color;

        return $this;
    }

    /**
     * @param array<Action | ActionGroup> | ActionGroup | Closure
     */
    public function headerActions(array | Closure | null $actions): static
    {
        $this->headerActions = $actions;

        return $this;
    }

    /**
     * @param array<Action | ActionGroup> | ActionGroup | Closure
     */
    public function messageActions(array | ActionGroup | Closure $actions): static
    {
        $this->messageActions = $actions;

        return $this;
    }

    public function autoScrollOnForeignMessagesThreshold(int | Closure | null $pixels): static
    {
        $this->autoScrollOnForeignMessagesThreshold = $pixels;

        return $this;
    }

    public function fileAttachmentsDisk(string | Closure | null $name): static
    {
        $this->fileAttachmentsDiskName = $name;

        return $this;
    }

    public function fileAttachmentsVisibility(string | Closure | null $visibility): static
    {
        $this->fileAttachmentsVisibility = $visibility;

        return $this;
    }

    public function getFileAttachmentUrlUsing(?Closure $callback): static
    {
        $this->getFileAttachmentUrlUsing = $callback;

        return $this;
    }

    public function modifyMessagesQueryUsing(?Closure $callback): static
    {
        $this->modifyMessagesQueryUsing = $callback;

        return $this;
    }

    public function manageConversationAction(?Closure $callback): static
    {
        $this->modifyManageConversationActionUsing = $callback;

        return $this;
    }

    public function uploadAttachmentAction(?Closure $callback): static
    {
        $this->modifyUploadAttachmentActionUsing = $callback;

        return $this;
    }

    public function getMessageActionsTimestampUsing(?Closure $callback): static
    {
        $this->getMessageActionsTimestampUsing = $callback;

        return $this;
    }

    public function getCopyMessageToClipboardActionUsing(?Closure $callback): static
    {
        $this->modifyCopyMessageToClipboardActionUsing = $callback;

        return $this;
    }

    public function editMessageAction(?Closure $callback): static
    {
        $this->modifyEditMessageActionUsing = $callback;

        return $this;
    }

    public function deleteMessageAction(?Closure $callback): static
    {
        $this->modifyDeleteMessageActionUsing = $callback;

        return $this;
    }

    public function sendMessageUsing(?Closure $callback = null): static
    {
        $this->sendMessageUsing = $callback;

        return $this;
    }

    public function updateMessageUsing(?Closure $callback = null): static
    {
        $this->updateMessageUsing = $callback;

        return $this;
    }

    public function modifySubmitMessageActionUsing(?Closure $callback = null): static
    {
        $this->modifySubmitMessageActionUsing = $callback;

        return $this;
    }

    public function modifyAttachmentAreaComponentUsing(?Closure $callback = null): static
    {
        $this->modifyAttachmentAreaComponentUsing = $callback;

        return $this;
    }

    public function modifyTextareaComponentUsing(?Closure $callback = null): static
    {
        $this->modifyTextareaComponentUsing = $callback;

        return $this;
    }

    public function getTargetMessageActionBannerTextUsing(?Closure $callback = null): static
    {
        $this->getTargetMessageActionBannerTextUsing = $callback;

        return $this;
    }

    public function modifyTargetMessageActionTextComponentUsing(?Closure $callback = null): static
    {
        $this->modifyTargetMessageActionTextComponentUsing = $callback;

        return $this;
    }

    public function modifyTargetMessageActionCancelActionUsing(?Closure $callback = null): static
    {
        $this->modifyTargetMessageActionCancelActionUsing = $callback;

        return $this;
    }

    public function canSendMessage(bool | Closure $condition = true): static
    {
        $this->canSendMessage = $condition;

        return $this;
    }

    public function canUpdateMessage(bool | Closure $condition = true): static
    {
        $this->canUpdateMessage = $condition;

        return $this;
    }

    public function canDeleteMessage(bool | Closure $condition = true): static
    {
        $this->canDeleteMessage = $condition;

        return $this;
    }

    public function persistActiveConversationInSession(bool | Closure $condition = true): static
    {
        $this->persistsActiveConversationInSession = $condition;

        return $this;
    }

    public function cacheUnsendMessagesOnConversationChange(bool | Closure $condition = true): static
    {
        $this->shouldCacheUnsendMessagesOnConversationChange = $condition;

        return $this;
    }

    public function modifyMessageImageAttachmentsLightboxJsUsing(?Closure $callback = null): static
    {
        $this->modifyMessageImageAttachmentsLightboxJsUsing = $callback;

        return $this;
    }

    public function getDefaultLoadedMessagesCount(): int
    {
        return $this->evaluate($this->defaultLoadedMessagesCount) ?? 15;
    }

    public function getMessagesLoadedPerPage(): int
    {
        return $this->evaluate($this->messagesLoadedPerPage) ?? 15;
    }

    /**
     * @param  Collection<int, Message>  $messages
     */
    public function getMessageAuthorName(Message $message, Authenticatable $messageAuthor, Collection $messages): string | Htmlable | null
    {
        return $this->evaluate($this->getMessageAuthorNameUsing, [
            'message' => $message,
            'messageAuthor' => $messageAuthor,
            'messages' => $messages,
        ], [
            Message::class => $message,
            Authenticatable::class => $messageAuthor,
            Collection::class => $messages,
        ]);
    }

    /**
     * @param  Collection<int, Message>  $messages
     */
    public function getMessageAuthorAvatar(Message $message, Authenticatable $messageAuthor, Collection $messages): string | Htmlable | null
    {
        return $this->evaluate($this->getMessageAuthorAvatarUsing, [
            'message' => $message,
            'messageAuthor' => $messageAuthor,
            'messages' => $messages,
        ], [
            Message::class => $message,
            Authenticatable::class => $messageAuthor,
            Collection::class => $messages,
        ]);
    }

    /**
     * @param  Collection<int, Message>  $messages
     */
    public function getMessageTimestamp(Message $message, Authenticatable $messageAuthor, Collection $messages): string | Htmlable | null
    {
        return $this->evaluate($this->getMessageTimestampUsing, [
            'message' => $message,
            'messageAuthor' => $messageAuthor,
            'messages' => $messages,
        ], [
            Message::class => $message,
            Authenticatable::class => $messageAuthor,
            Collection::class => $messages,
        ]);
    }

    /**
     * @param  Collection<int, Message>  $messages
     */
    public function getMessageContent(Message $message, Authenticatable $messageAuthor, Collection $messages): string | Htmlable | null
    {
        return $this->evaluate($this->getMessageContentUsing, [
            'message' => $message,
            'messageAuthor' => $messageAuthor,
            'messages' => $messages,
        ], [
            Message::class => $message,
            Authenticatable::class => $messageAuthor,
            Collection::class => $messages,
        ]);
    }

    /**
     * @param  Collection<int, Message>  $messages
     */
    public function getMessageDividerContent(Message $message, Authenticatable $messageAuthor, Collection $messages): string | Htmlable | null
    {
        return $this->evaluate($this->messageDividerContent, [
            'message' => $message,
            'messageAuthor' => $messageAuthor,
            'messages' => $messages,
        ], [
            Message::class => $message,
            Authenticatable::class => $messageAuthor,
            Collection::class => $messages,
        ]);
    }

    /**
     * @param  Collection<int, Message>  $messages
     * @param  Collection<int, Message>  $unreadMessages
     */
    public function shouldShowNewMessagesDivider(Message $message, Authenticatable $messageAuthor, Collection $messages, Collection $unreadMessages): bool
    {
        return (bool) $this->evaluate($this->shouldShowNewMessagesDivider, [
            'message' => $message,
            'messageAuthor' => $messageAuthor,
            'messages' => $messages,
            'unreadMessages' => $unreadMessages,
        ], [
            Message::class => $message,
            Authenticatable::class => $messageAuthor,
        ]);
    }

    /**
     * @param  Collection<int, Message>  $messages
     * @param  Collection<int, Message>  $unreadMessages
     */
    public function getNewMessagesDividerContent(Message $message, Authenticatable $messageAuthor, Collection $messages, Collection $unreadMessages): string | Htmlable | null
    {
        return $this->evaluate($this->getNewMessagesDividerContentUsing, [
            'message' => $message,
            'messageAuthor' => $messageAuthor,
            'messages' => $messages,
            'unreadMessages' => $unreadMessages,
        ], [
            Message::class => $message,
            Authenticatable::class => $messageAuthor,
        ]);
    }

    /**
     * @param  Collection<int, Message>  $messages
     * @param  Collection<int, Message>  $unreadMessages
     */
    public function getNewMessagesDividerColor(Message $message, Authenticatable $messageAuthor, Collection $messages, Collection $unreadMessages): string | array
    {
        return $this->evaluate($this->newMessagesDividerColor, [
            'message' => $message,
            'messageAuthor' => $messageAuthor,
            'messages' => $messages,
            'unreadMessages' => $unreadMessages,
        ], [
            Message::class => $message,
            Authenticatable::class => $messageAuthor,
        ]) ?? 'primary';
    }

    /**
     * @param  Collection<int, Message>  $messages
     */
    public function getMessageColor(Message $message, Authenticatable $messageAuthor, Collection $messages): string | array
    {
        return $this->evaluate($this->messageColor, [
            'message' => $message,
            'messageAuthor' => $messageAuthor,
            'messages' => $messages,
        ], [
            Message::class => $message,
            Authenticatable::class => $messageAuthor,
            Collection::class => $messages,
        ]) ?? 'gray';
    }

    /**
     * @return array<Action | ActionGroup>
     */
    public function getHeaderActions(): array
    {
        return Arr::wrap($this->evaluate($this->headerActions)) ?? [];
    }

    /**
     * @return array<Action | ActionGroup>
     */
    public function getMessageActions(): array
    {
        return Arr::wrap($this->evaluate($this->messageActions) ?? []);
    }

    public function getAutoScrollOnForeignMessagesThreshold(): int
    {
        return $this->evaluate($this->autoScrollOnForeignMessagesThreshold) ?? 300;
    }

    public function getFileAttachmentsDisk(): Filesystem
    {
        return Storage::disk($this->getFileAttachmentsDiskName());
    }

    public function getFileAttachmentsDiskName(): string
    {
        $name = $this->evaluate($this->fileAttachmentsDiskName);

        if (filled($name)) {
            return $name;
        }

        $name = config('filament.default_filesystem_disk');

        if ($name !== 'local') {
            return $name;
        }

        if ($this->getFileAttachmentsVisibility() !== 'public') {
            return $name;
        }

        return 'public';
    }

    public function getFileAttachmentsVisibility(): string
    {
        return $this->evaluate($this->fileAttachmentsVisibility) ?? 'public';
    }

    public function getFileAttachmentUrl(mixed $file): ?string
    {
        if ($this->getFileAttachmentUrlUsing) {
            return $this->evaluate($this->getFileAttachmentUrlUsing, [
                'file' => $file,
            ]);
        }

        /** @var FilesystemAdapter $storage */
        $storage = $this->getFileAttachmentsDisk();

        try {
            if (! $storage->exists($file)) {
                return null;
            }
        } catch (UnableToCheckFileExistence $exception) {
            return null;
        }

        if ($this->getFileAttachmentsVisibility() === 'private') {
            try {
                return $storage->temporaryUrl(
                    $file,
                    now()->addMinutes(30)->endOfHour(),
                );
            } catch (Throwable $exception) {
                // This driver does not support creating temporary URLs.
            }
        }

        return $storage->url($file);
    }

    /**
     * @return Builder<Message>|null
     */
    public function getMessagesQuery(bool $shouldPaginate = true): ?Builder
    {
        /* @var ConversationManager $livewire */
        $livewire = $this->getLivewire();
        $conversation = $livewire->getActiveConversation();

        if (! $conversation) {
            return null;
        }

        /* @var Builder<Message> $query */
        $query = $conversation->messages()
            ->getQuery()
            ->orderBy('created_at', 'desc');

        if ($shouldPaginate) {
            $limit = $this->getDefaultLoadedMessagesCount()
                + (($livewire->getActiveConversationMessagesPage() - 1) * $this->getMessagesLoadedPerPage());

            $extra = count(array_filter($livewire->messageChangesDuringConversationSession, static fn (array $data) => $data['exists'] === true));

            $query->limit($limit + $extra);
        }

        if ($this->modifyMessagesQueryUsing) {
            $query = $this->evaluate($this->modifyMessagesQueryUsing, [
                'query' => $query,
            ], [
                Builder::class => $query,
            ]) ?? $query;
        }

        return $query;
    }

    #[ExposedLivewireMethod]
    public function paginateToMessage(string $messageKey): void
    {
        /* @var ConversationManager $livewire */
        $livewire = $this->getLivewire();
        $conversation = $livewire->getActiveConversation();

        /* @var ?Message $targetMessage */
        $targetMessage = $this->getMessagesQuery(false)->whereKey($messageKey)->first();

        if (! $targetMessage) {
            return;
        }

        $messagesBeforeTargetMessageCount = $this->getMessagesQuery(false)
            ->where('messages.created_at', '>=', $targetMessage->created_at)
            ->count();

        $defaultLoadedMessagesCount = $this->getDefaultLoadedMessagesCount();

        if ($messagesBeforeTargetMessageCount <= $defaultLoadedMessagesCount) {
            return;
        }

        $livewire->activeConversationMessagesPage = 1 + (int) ceil(($messagesBeforeTargetMessageCount - $defaultLoadedMessagesCount) / $this->getMessagesLoadedPerPage());
    }

    public function isAuthorizedToSendMessage(): bool
    {
        return (bool) $this->evaluate($this->canSendMessage);
    }

    public function isAuthorizedToUpdateMessage(Message $message): bool
    {
        return (bool) $this->evaluate($this->canUpdateMessage, [
            'message' => $message,
        ], [
            Message::class => $message,
        ]);
    }

    public function isAuthorizedToDeleteMessage(Message $message): bool
    {
        return (bool) $this->evaluate($this->canDeleteMessage, [
            'message' => $message,
        ], [
            Message::class => $message,
        ]);
    }

    public function shouldPersistActiveConversationInSession(): bool
    {
        return (bool) $this->evaluate($this->persistsActiveConversationInSession);
    }

    public function shouldCacheUnsendMessagesOnConversationChange(): bool
    {
        return (bool) $this->evaluate($this->shouldCacheUnsendMessagesOnConversationChange);
    }

    /**
     * @param Collection<int, Message> $messages
     */
    public function getMessageImageAttachmentsLightboxJsUsing(Message $message, Authenticatable $messageAuthor, Collection $messages): ?string
    {
        return $this->evaluate($this->modifyMessageImageAttachmentsLightboxJsUsing, [
            'message' => $message,
            'messageAuthor' => $messageAuthor,
            'messages' => $messages,
        ], [
            Message::class => $message,
            Authenticatable::class => $messageAuthor,
            Collection::class => $messages,
        ]);
    }

    public function getUploadAttachmentAction(): Action
    {
        $action = UploadAttachmentAction::make();

        if ($this->modifyUploadAttachmentActionUsing) {
            $action = $this->evaluate($this->modifyUploadAttachmentActionUsing, [
                'action' => $action,
            ], [
                Action::class => $action,
            ]) ?? $action;
        }

        return $action;
    }

    public function getManageConversationAction(): Action
    {
        $action = ManageConversationAction::make();

        if ($this->modifyManageConversationActionUsing) {
            $action = $this->evaluate($this->modifyManageConversationActionUsing, [
                'action' => $action,
            ], [
                Action::class => $action,
            ]) ?? $action;
        }

        return $action;
    }

    public function sendMessage(array $data, array $attachments, array $attachmentFileNames, ?string $messageContent): ?Message
    {
        return $this->evaluate($this->sendMessageUsing, [
            'data' => $data,
            'attachments' => $attachments,
            'attachmentFileNames' => $attachmentFileNames,
            'messageContent' => $messageContent,
        ]);
    }

    public function updateMessage(array $data, array $attachments, array $attachmentFileNames, ?string $messageContent): bool
    {
        return (bool) $this->evaluate($this->updateMessageUsing, [
            'data' => $data,
            'attachments' => $attachments,
            'attachmentFileNames' => $attachmentFileNames,
            'messageContent' => $messageContent,
        ]);
    }

    public function getSubmitMessageAction(): Action
    {
        $action = SubmitMessageAction::make();

        if ($this->modifySubmitMessageActionUsing) {
            $action = $this->evaluate($this->modifySubmitMessageActionUsing, [
                'action' => $action,
            ], [
                SubmitMessageAction::class => $action,
            ]) ?? $action;
        }

        return $action;
    }

    public function getMessageActionsTimestamp(Message $message): string
    {
        return $this->evaluate($this->getMessageActionsTimestampUsing, [
            'message' => $message,
        ], [
            Message::class => $message,
        ]);
    }

    public function getCopyMessageToClipboardAction(): Action
    {
        $action = CopyMessageToClipboardAction::make();

        if ($this->modifyCopyMessageToClipboardActionUsing) {
            $action = $this->evaluate($this->modifyCopyMessageToClipboardActionUsing, [
                'action' => $action,
            ], [
                CopyMessageToClipboardAction::class => $action,
            ]) ?? $action;
        }

        return $action;
    }

    public function getEditMessageAction(): Action
    {
        $action = EditMessageAction::make()
            ->visible(fn (?Message $message): bool => $message && $this->isAuthorizedToUpdateMessage($message));

        if ($this->modifyEditMessageActionUsing) {
            $action = $this->evaluate($this->modifyEditMessageActionUsing, [
                'action' => $action,
            ], [
                EditMessageAction::class => $action,
                Action::class => $action,
            ]) ?? $action;
        }

        return $action;
    }

    public function getDeleteMessageAction(): Action
    {
        $action = DeleteMessageAction::make()
            ->visible(fn (?Message $message): bool => $message && $this->isAuthorizedToDeleteMessage($message));

        if ($this->modifyDeleteMessageActionUsing) {
            $action = $this->evaluate($this->modifyDeleteMessageActionUsing, [
                'action' => $action,
            ], [
                DeleteMessageAction::class => $action,
                Action::class => $action,
            ]) ?? $action;
        }

        return $action;
    }

    public function getAttachmentAreaComponent(): Field
    {
        $component = AttachmentArea::make('attachments')
            ->getFileAttachmentNameUsing($this->getFileAttachmentName(...))
            ->getFileAttachmentToolbarUsing($this->getFileAttachmentToolbar(...))
            ->renderImageAttachmentAsStandaloneImage($this->shouldRenderImageAttachmentAsStandaloneImage(...))
            ->previewImageAttachment($this->shouldPreviewImageAttachment(...))
            ->fileAttachmentIcon($this->getFileAttachmentIcon(...))
            ->fileAttachmentIconColor($this->getFileAttachmentIconColor(...))
            ->fileAttachmentMimeTypeBadgeLabel($this->getFileAttachmentMimeTypeBadgeLabel(...))
            ->fileAttachmentMimeTypeBadgeIcon($this->getFileAttachmentMimeTypeBadgeIcon(...))
            ->fileAttachmentMimeTypeBadgeColor($this->getFileAttachmentMimeTypeBadgeColor(...))
            ->requiredWithout('messageContent')
            ->validationMessages([
                'required_without' => __('filament-converse::conversation-thread.validation.message-required'),
            ])
            ->model(
                fn (ConversationManager $livewire) => $livewire->targetMessageActionType === MessageActionType::EDIT && $livewire->targetMessageKey
                    ? $this->getMessagesQuery(false)->find($livewire->targetMessageKey)
                    : null
            );

        if ($this->modifyAttachmentAreaComponentUsing) {
            $component = $this->evaluate($this->modifyAttachmentAreaComponentUsing, [
                'component' => $component,
            ], [
                AttachmentArea::class => $component,
            ]) ?? $component;
        }

        return $component;
    }

    public function getTextareaComponent(): Field
    {
        $component = Textarea::make('messageContent')
            ->hiddenLabel()
            ->placeholder(__('filament-converse::conversation-thread.message-input.placeholder'))
            ->autosize()
            ->autofocus()
            ->maxLength(65535)
            ->requiredWithout('attachments')
            ->validationMessages([
                'required_without' => __('filament-converse::conversation-thread.validation.message-required'),
            ])
            ->extraAttributes([
                'style' => 'max-height: 8rem; overflow: auto',
            ])
            ->extraAlpineAttributes([
                'x-on:keydown' => "\$nextTick(() => \$dispatch('filament-converse-fire-user-typing-event'))",
            ]);

        if ($this->modifyTextareaComponentUsing) {
            $component = $this->evaluate($this->modifyTextareaComponentUsing, [
                'component' => $component,
            ], [
                Textarea::class => $component,
            ]) ?? $component;
        }

        return $component;
    }

    public function getTargetMessageActionBanner(): ?Component
    {
        $livewire = $this->getLivewire();

        if ($livewire->hasNoTargetMessageAction()) {
            return null;
        }

        /* @var string $targetMessageKey */
        $targetMessageKey = $livewire->targetMessageKey;
        /* @var MessageActionType $targetMessageActionType */
        $targetMessageActionType = $livewire->targetMessageActionType;

        $textComponent = Text::make(fn () => $this->evaluate($this->getTargetMessageActionBannerTextUsing))
            ->extraAttributes([
                'x-on:click' => 'navigateToMessage(' . Js::from($targetMessageKey) . ',' . Js::from($targetMessageActionType) . ')',
            ]);
        $action = CancelTargetMessageAction::make();

        if ($this->modifyTargetMessageActionTextComponentUsing) {
            $textComponent = $this->evaluate($this->modifyTargetMessageActionTextComponentUsing, [
                'component' => $textComponent,
            ], [
                Text::class => $textComponent,
            ]) ?? $textComponent;
        }

        if ($this->modifyTargetMessageActionCancelActionUsing) {
            $action = $this->evaluate($this->modifyTargetMessageActionCancelActionUsing, [
                'action' => $action,
            ], [
                CancelTargetMessageAction::class => $action,
            ]) ?? $action;
        }

        return Flex::make([
            $textComponent,
            $action,
        ]);
    }

    /**
     * @return array<mixed>
     */
    protected function resolveDefaultClosureDependencyForEvaluationByName(string $parameterName): array
    {
        $livewire = $this->getLivewire();

        return match ($parameterName) {
            'conversation',
            'activeConversation' => [$this->getActiveConversation()],
            'messages' => [$this->getMessagesQuery(false)?->get()],
            'livewire' => [$livewire],
            default => []
        };
    }

    /**
     * @return array<mixed>
     */
    protected function resolveDefaultClosureDependencyForEvaluationByType(string $parameterType): array
    {
        $livewire = $this->getLivewire();

        return match ($parameterType) {
            Conversation::class => [$this->getActiveConversation()],
            Collection::class => [$this->getMessagesQuery(false)?->get()],
            ConversationManager::class => [$livewire],
            default => []
        };
    }
}
