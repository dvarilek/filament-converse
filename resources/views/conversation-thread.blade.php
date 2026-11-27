@php
    use Dvarilek\FilamentConverse\Models\Collections\ConversationParticipationCollection;
    use Dvarilek\FilamentConverse\Models\Conversation;
    use Dvarilek\FilamentConverse\Models\ConversationParticipation;
    use Dvarilek\FilamentConverse\Models\Message;
    use Dvarilek\FilamentConverse\Schemas\Components\ConversationThread;
    use Dvarilek\FilamentConverse\View\Components\ConversationMessageComponent;
    use Dvarilek\FilamentConverse\View\Components\NewMessagesDividerComponent;
    use Filament\Actions\Action;
    use Filament\Actions\ActionGroup;
    use Filament\Schemas\Components\Icon;
    use Filament\Support\Icons\Heroicon;
    use Illuminate\Contracts\Filesystem\Filesystem;
    use Illuminate\Contracts\Support\Htmlable;
    use Illuminate\Support\Collection;
    use Illuminate\View\ComponentAttributeBag;

    use function Filament\Support\generate_icon_html;

    $id = $getId();
    $fieldWrapperView = $getFieldWrapperView();
    $extraAttributeBag = $getExtraAttributeBag();
    $key = $getKey();
    $statePath = $getStatePath();
    $isDisabled = $isDisabled();

    /* @var Conversation | null $conversation */
    $conversation = $getActiveConversation();
    $conversationKey = $conversation?->getKey();
    $hasConversation = filled($conversation);

    /* @var Collection<int, Message> $messages */
    $messages = $getMessagesQuery()?->get()?->reverse() ?? [];
    $totalMessagesCount = $getMessagesQuery(shouldPaginate: false)?->count() ?? 0;
    /* @var ComponentAttributeBag $extraMessageAttributeBag */
    $extraMessageAttributeBag = $getExtraMessageAttributeBag();

    $headerActions = array_filter(
        $getChildComponents(ConversationThread::HEADER_ACTIONS_KEY),
        static fn (Action | ActionGroup $action) => $action->isVisible()
    );
@endphp

<div
    wire:key="conversation-thread-{{ $conversationKey }}"
    @if ($hasConversation)
        x-load
        x-load-src="{{ \Filament\Support\Facades\FilamentAsset::getAlpineComponentSrc('conversation-thread', 'dvarilek/filament-converse') }}"
        x-data="conversationThread({
                    key: @js($key),
                    conversationKey: @js($conversationKey),
                    autoScrollOnForeignMessagesThreshold: @js($getAutoScrollOnForeignMessagesThreshold()),
                    shouldDispatchUserTypingEvent: @js($shouldDispatchUserTypingEvent()),
                    userTypingEventDispatchThreshold: @js($getUserTypingEventDispatchThreshold()),
                    $wire,
                })"
        x-on:filament-converse-fire-user-typing-event.window="fireUserTypingEvent($event)"
        x-ref="uploadDropZoneRef"
    @endif
    {{
        $getExtraAttributeBag()
            ->class([
                'fi-converse-conversation-thread',
            ])
    }}
>
    <div class="fi-converse-conversation-thread-header">
        <div class="fi-converse-conversation-thread-header-content">
            <x-filament::icon-button
                x-cloak
                color="gray"
                :icon="\Filament\Support\Icons\Heroicon::OutlinedBars3"
                class="fi-converse-conversation-thread-header-expand-list-button"
                icon-size="lg"
                x-on:click="showConversationListSidebar = !showConversationListSidebar"
            />

            @if ($hasConversation)
                @php
                    $conversationName = $getConversationName($conversation);
                    $shouldShowConversationImage = $shouldShowConversationImage($conversation);
                @endphp

                @if ($shouldShowConversationImage)
                    <x-filament-converse::conversation-image
                        :conversation="$conversation"
                        :conversation-name="$conversationName"
                        :conversation-image-url="$getConversationImageUrl($conversation)"
                        :get-default-conversation-image-data="$getDefaultConversationImageData"
                    />
                @endif

                <h2 class="fi-converse-conversation-thread-header-heading">
                    {{ $conversationName }}
                </h2>
            @endif
        </div>

        @if ($hasConversation && count($headerActions))
            <div class="fi-converse-conversation-thread-header-actions">
                @foreach ($headerActions as $action)
                    {{ $action }}
                @endforeach
            </div>
        @endif
    </div>

    <div
        class="fi-converse-conversation-thread-content"
        @if ($hasConversation && count($messages))
            x-ref="conversationThreadContent"
            wire:key="fi-converse-conversation-thread-content-{{ $id }}-{{ $key }}"
            x-init="scrollToBottom()"
        @endif
    >
        @if ($renderedMessagesCount = count($messages))
            @php
                /* @var Filesystem $fileAttachmentsDisk */
                $fileAttachmentsDisk = $getFileAttachmentsDisk();

                /* @var ConversationParticipation $currentAuthenticatedUserParticipation */
                $currentAuthenticatedUserParticipation = $this->getActiveConversationAuthenticatedUserParticipation();
                $latestMessage = $messages->last();

                $shouldMarkConversationAsRead = $shouldMarkConversationAsRead();
                /* @var array<string, array{readBy: list<ConversationParticipation>, readByAsLastMessage: list<ConversationParticipation>}> $messageReadsMap */
                $messageReadsMap = $getMessageReadsMap($messages);
                /* @var Collection<int, Message> $unreadMessages */
                $unreadMessages = ($lastReadAt = $currentAuthenticatedUserParticipation->last_read_at)
                    ? $messages->filter(static fn (Message $message) => $lastReadAt->lt($message->created_at))
                    : $messages;
            @endphp

            @if ($renderedMessagesCount < $totalMessagesCount)
                <div
                    x-cloak
                    x-show="isLoadingMoreMessages"
                    class="fi-converse-conversation-thread-messages-load-more-message-loading-indicator"
                >
                    {{ \Filament\Support\generate_loading_indicator_html() }}
                </div>

                <div
                    x-intersect="loadMoreMessages()"
                    aria-hidden="true"
                ></div>
            @endif

            @foreach ($messages as $message)
                @php
                    $messageKey = $message->getKey();
                    $conversationParticipationKeyName = (new ConversationParticipation)->getKeyName();
                    $messageAuthor = $conversation->participations->firstWhere($conversationParticipationKeyName, $message->author_id)->participant;
                    $isAuthoredByAuthenticatedUser = $messageAuthor->getKey() === auth()->id();
                    $messageAuthorName = $getMessageAuthorName($message, $messageAuthor, $messages);
                    $messageAuthorAvatar = $getMessageAuthorAvatar($message, $messageAuthor, $messages);
                    $messageTimestamp = $getMessageTimestamp($message, $messageAuthor, $messages);
                    $messageContent = $getMessageContent($message, $messageAuthor, $messages);
                    /* @var array<string, string> $messageFileAttachments */
                    $messageFileAttachments = array_combine($message->attachments, $message->attachment_file_names);
                    $messageDividerContent = $getMessageDividerContent($message, $messageAuthor, $messages);
                    $messageColor = $getMessageColor($message, $messageAuthor, $messages);
                    $hasMessageAuthorName = filled($messageAuthorName);
                    $hasMessageTimestamp = filled($messageTimestamp);

                    /* @var ConversationParticipationCollection<int, ConversationParticipation> $readByParticipations */
                    $readByParticipations = new ConversationParticipationCollection($messageReadsMap[$messageKey]['readBy'] ?? []);
                    /* @var ConversationParticipationCollection<int, ConversationParticipation> $readByParticipationsAsLastMessage */
                    $readByParticipationsAsLastMessage = new ConversationParticipationCollection($messageReadsMap[$messageKey]['readByAsLastMessage'] ?? []);
                    $showReadReceipt = $shouldShowReadReceipts($message, $readByParticipations, $readByParticipationsAsLastMessage, $messages);

                    $isMessageUnread = $unreadMessages->contains(static fn (Message $msg) => $msg->getKey() === $messageKey);
                    $markConversationAsRead = $messageKey === $latestMessage->getKey() && $isMessageUnread && $shouldMarkConversationAsRead;
                    $showNewMessagesDivider = $shouldShowNewMessagesDivider($message, $messageAuthor, $messages, $unreadMessages);
                @endphp

                <div
                    @if ($markConversationAsRead)
                        x-intersect.threshold.50.once="
                            await $wire.callSchemaComponentMethod(@js($key), 'markCurrentConversationAsRead')

                            $wire.$refresh()
                        "
                    @endif
                    {{
                        $extraMessageAttributeBag
                            ->class([
                                'fi-converse-conversation-thread-message-container',
                                'fi-converse-conversation-thread-message-container-reversed' => $isAuthoredByAuthenticatedUser,
                            ])
                    }}
                >
                    @if ($showNewMessagesDivider && filled($newMessagesDividerContent = $getNewMessagesDividerContent($message, $messageAuthor, $messages, $unreadMessages)))
                        @if ($newMessagesDividerContent instanceof Htmlable)
                            {{ $newMessagesDividerContent }}
                        @else
                            @php
                                $newMessagesDividerColor = $getNewMessagesDividerColor($message, $messageAuthor, $messages, $unreadMessages);
                            @endphp

                            <div
                                {{
                                    (new ComponentAttributeBag)
                                        ->color(NewMessagesDividerComponent::class, $newMessagesDividerColor)
                                        ->class([
                                            'fi-converse-conversation-thread-new-messages-divider-content',
                                        ])
                                }}
                            >
                                <div
                                    class="fi-converse-conversation-thread-unread-messages-divider-separator"
                                ></div>
                                <div
                                    class="fi-converse-conversation-thread-unread-messages-divider-text"
                                >
                                    {{ $newMessagesDividerContent }}
                                </div>
                                <div
                                    class="fi-converse-conversation-thread-unread-messages-divider-separator"
                                ></div>
                            </div>
                        @endif
                    @endif

                    @if (filled($messageDividerContent))
                        @if ($messageDividerContent instanceof Htmlable)
                            {{ $messageDividerContent }}
                        @else
                            <div
                                class="fi-converse-conversation-thread-message-divider-content"
                            >
                                {{ $messageDividerContent }}
                            </div>
                        @endif
                    @endif

                    <div
                        id="fi-converse-conversation-thread-message-layout-{{ $messageKey }}"
                        @class([
                            'fi-converse-target-message-highlight' => $this->isReplyingToMessage($messageKey) || $this->isEditingMessage($messageKey),
                            'fi-converse-conversation-thread-message-layout group',
                        ])
                    >
                        @if (filled($messageAuthorAvatar))
                            @if ($messageAuthorAvatar instanceof Htmlable)
                                {{ $messageAuthorAvatar }}
                            @else
                                <x-filament::avatar
                                    class="fi-converse-conversation-thread-message-avatar"
                                    :src="$messageAuthorAvatar"
                                    :alt="$messageAuthorName"
                                    size="md"
                                />
                            @endif
                        @endif

                        <div
                            class="fi-converse-conversation-thread-message-content"
                        >
                            @if (($repliedToMessageKey = $message->reply_to_message_id) && filled($repliedToMessage = $getMessagesQuery(false)->find($repliedToMessageKey)))
                                @php
                                    $repliedToMessageAuthor = $conversation->participations->firstWhere($conversationParticipationKeyName, $repliedToMessage->author_id)->participant;
                                    $repliedToMessageAuthorName = $getRepliedToMessageAuthorName($repliedToMessage, $message, $repliedToMessageAuthor, $messages);
                                    $repliedToMessageAuthorAvatar = $getRepliedToMessageAuthorAvatar($repliedToMessage, $message, $repliedToMessageAuthor, $messages);
                                    $repliedToMessageContent = $getRepliedToMessageContent($repliedToMessage, $message, $repliedToMessageAuthor, $messages);

                                    $hasRepliedToMessageAuthorName = filled($repliedToMessageAuthorName);
                                    $hasRepliedToMessageAuthorAvatar = filled($repliedToMessageAuthorAvatar);
                                    $hasRepliedToMessageContent = filled($repliedToMessageContent);
                                @endphp

                                @if ($hasRepliedToMessageAuthorName || $hasRepliedToMessageAuthorAvatar || $hasRepliedToMessageContent)
                                    <div
                                        class="fi-converse-conversation-thread-replied-to-message-layout"
                                        x-on:click="navigateToMessage(@js($repliedToMessageKey))"
                                        @if (filled($repliedToMessageToolbar = $getRepliedToMessageToolbar($repliedToMessage, $message, $repliedToMessageAuthor, $messages)))
                                            x-tooltip="{
                                                content: @js($repliedToMessageToolbar),
                                                theme: $store.theme,
                                                allowHTML: @js($repliedToMessageToolbar instanceof Htmlable),
                                            }"
                                        @endif
                                    >
                                        <div
                                            class="fi-converse-conversation-thread-reply-curve"
                                            content=""
                                        ></div>

                                        @if ($hasRepliedToMessageAuthorAvatar)
                                            @if ($repliedToMessageAuthorAvatar instanceof Htmlable)
                                                {{ $repliedToMessageAuthorAvatar }}
                                            @else
                                                <x-filament::avatar
                                                    class="fi-converse-conversation-thread-message-avatar"
                                                    :src="$repliedToMessageAuthorAvatar"
                                                    :alt="$repliedToMessageAuthorName"
                                                    size="sm"
                                                />
                                            @endif
                                        @endif

                                        @if ($hasRepliedToMessageAuthorName)
                                            <div
                                                class="fi-converse-conversation-thread-replied-to-message-author-container"
                                            >
                                                <div
                                                    class="fi-converse-conversation-thread-replied-to-message-author-name"
                                                >
                                                    {{ $repliedToMessageAuthorName }}
                                                </div>
                                                <div>:</div>
                                            </div>
                                        @endif

                                        @if ($hasRepliedToMessageContent)
                                            <div
                                                class="fi-converse-conversation-thread-replied-to-message-content"
                                            >
                                                @if ($repliedToMessageContent instanceof Htmlable)
                                                    {{ $repliedToMessageContent }}
                                                @else
                                                    <p>
                                                        {{ $repliedToMessageContent }}
                                                    </p>

                                                    @if (filled($repliedToMessage->attachments))
                                                        {{ generate_icon_html(Heroicon::OutlinedDocumentText) }}
                                                    @endif
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                @endif
                            @endif

                            @if ($hasMessageAuthorName || $hasMessageTimestamp)
                                <div
                                    class="fi-converse-conversation-thread-message-heading"
                                >
                                    @if ($hasMessageAuthorName)
                                        <div
                                            class="fi-converse-conversation-thread-message-author-name"
                                        >
                                            {{ $messageAuthorName }}
                                        </div>
                                    @endif

                                    @if ($hasMessageTimestamp)
                                        <div
                                            class="fi-converse-conversation-thread-message-timestamp"
                                        >
                                            {{ $messageTimestamp }}
                                        </div>
                                    @endif
                                </div>
                            @endif

                            <div
                                class="fi-converse-conversation-thread-message"
                            >
                                <div
                                    class="fi-converse-conversation-thread-message-body-container"
                                >
                                    <div
                                        {{
                                            (new ComponentAttributeBag)
                                                ->color(ConversationMessageComponent::class, $messageColor)
                                                ->class([
                                                    'fi-converse-conversation-thread-message-body',
                                                ])
                                        }}
                                    >
                                        @if (filled($messageContent))
                                            @if ($messageContent instanceof Htmlable)
                                                {{ $messageContent }}
                                            @else
                                                <p>
                                                    {{ $messageContent }}
                                                </p>
                                            @endif
                                        @endif

                                        @if (count($messageFileAttachments))
                                            @php
                                                $messageContext = [
                                                    'message' => $message,
                                                    'messageAuthor' => $messageAuthor,
                                                    'messages' => $messages,
                                                ];

                                                $imageAttachmentsCount = 0;
                                                $shouldRenderAllImageAttachmentsAsStandaloneImages = true;

                                                foreach ($messageFileAttachments as $attachmentName => $attachmentOriginalName) {
                                                    $attachmentMimeType = $fileAttachmentsDisk->mimeType($attachmentName);

                                                    if ($isFileAttachmentImage = $isImageMimeType($attachmentMimeType)) {
                                                        $imageAttachmentsCount++;
                                                    }

                                                    if (! $isFileAttachmentImage || ! $shouldRenderImageAttachmentAsStandaloneImage($attachmentName, $attachmentOriginalName, $attachmentMimeType, $messageContext)) {
                                                        $shouldRenderAllImageAttachmentsAsStandaloneImages = false;
                                                    }
                                                }
                                            @endphp

                                            <div
                                                @if ($imageAttachmentsCount > 0)
                                                    x-data="{
                                                        lightbox: GLightbox({selector: '.fi-converse-glightbox'}),

                                                        init() {
                                                            const modifyLightboxUsing = {!! $getMessageImageAttachmentsLightboxJsUsing($message, $messageAuthor, $messages) ?? 'null' !!};

                                                            if (typeof modifyLightboxUsing === 'function') {
                                                                this.lightbox = modifyLightboxUsing(this.lightbox);
                                                            }
                                                        },
                                                    }"
                                                @endif

                                                @class([
                                                    'fi-converse-conversation-thread-message-attachments',
                                                    'fi-converse-conversation-thread-message-attachments-with-generic-attachments' => ! $shouldRenderAllImageAttachmentsAsStandaloneImages,
                                                ])
                                            >
                                                @foreach ($messageFileAttachments as $attachmentName => $attachmentOriginalName)
                                                    @php
                                                        $attachmentMimeType = $fileAttachmentsDisk->mimeType($attachmentName);
                                                        $hasImageMimeType = $isImageMimeType($attachmentMimeType);
                                                    @endphp

                                                    <x-filament-converse::conversation-attachment
                                                        :has-image-mime-type="$hasImageMimeType"
                                                        :file-attachment-name="$getFileAttachmentName($attachmentName, $attachmentOriginalName, $attachmentMimeType, $messageContext)"
                                                        :file-attachment-toolbar="$getFileAttachmentToolbar($attachmentName, $attachmentOriginalName, $attachmentMimeType, $messageContext)"
                                                        :should-render-image-attachment-as-standalone-image="$shouldRenderImageAttachmentAsStandaloneImage($attachmentName, $attachmentOriginalName, $attachmentMimeType, $messageContext)"
                                                        :file-attachment-url="$hasImageMimeType ? $getFileAttachmentUrl($attachmentName) : null"
                                                        :should-preview-image-attachment="$shouldPreviewImageAttachment($attachmentName, $attachmentOriginalName, $attachmentMimeType, $messageContext)"
                                                        :file-attachment-icon="$getFileAttachmentIcon($attachmentName, $attachmentOriginalName, $attachmentMimeType, $messageContext)"
                                                        :mime-type-badge-label="$getFileAttachmentMimeTypeBadgeLabel($attachmentName, $attachmentOriginalName, $attachmentMimeType, $messageContext)"
                                                        :mime-type-badge-icon="$getFileAttachmentMimeTypeBadgeIcon($attachmentName, $attachmentOriginalName, $attachmentMimeType, $messageContext)"
                                                        :mime-type-badge-color="$getFileAttachmentMimeTypeBadgeColor($attachmentName, $attachmentOriginalName, $attachmentMimeType, $messageContext)"
                                                        :image-attachment-container-extra-attributes-bag="
                                                           (new ComponentAttributeBag)
                                                                ->class(['fi-converse-image-attachment-container-grid'])
                                                        "
                                                        :generic-attachment-container-extra-attributes-bag="
                                                            (new ComponentAttributeBag)
                                                                ->class(['fi-converse-generic-attachment-container-grid'])
                                                        "
                                                        :image-attachment-extra-attributes-bag="
                                                            (new ComponentAttributeBag)
                                                                ->merge([
                                                                    'class' => 'fi-converse-glightbox',
                                                                    'data-gallery' => 'fi-converse-message-image-attachments-' . $messageKey
                                                                ])
                                                        "
                                                    />
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                </div>

                                <div
                                    class="fi-converse-conversation-thread-message-actions"
                                >
                                    @php
                                        /* @var list<Action | ActionGroup> $actions */
                                        $actions = $getChildComponents(ConversationThread::MESSAGE_ACTIONS_KEY);

                                        $stack = collect($actions);

                                        while ($action = $stack->shift()) {
                                            if ($action instanceof ActionGroup) {
                                                $stack->push(...$action->getFlatActions());
                                            } else {
                                                $action
                                                    ->record($message)
                                                    ->arguments([
                                                        'recordKey' => $messageKey,
                                                    ]);
                                            }
                                        }
                                    @endphp

                                    @foreach ($actions as $action)
                                        {{ $action }}
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>

                    @if ($showReadReceipt && ($shortenedReadReceiptMessage = $getShortenedReadReceiptMessage($message, $readByParticipations, $readByParticipationsAsLastMessage, $messages)))
                        @php
                            $showFullReadReceiptMessage = $shouldShowFullReadReceiptMessage($message, $readByParticipations, $readByParticipationsAsLastMessage, $messages);
                        @endphp

                        <div
                            class="fi-converse-conversation-thread-read-receipt"
                            @if ($showFullReadReceiptMessage)
                                x-data="{ expanded: false }"
                                x-on:click="expanded = ! expanded"
                            @endif
                        >
                            @if ($showFullReadReceiptMessage)
                                <span x-show="expanded">
                                    {{ $getFullReadReceiptMessage($message, $readByParticipations, $readByParticipationsAsLastMessage, $messages) }}
                                </span>
                                <span x-show="! expanded">
                                    {{ $shortenedReadReceiptMessage }}
                                </span>
                            @endif

                            <span>
                                {{ $shortenedReadReceiptMessage }}
                            </span>
                        </div>
                    @endif
                </div>
            @endforeach
        @else
            @if ($emptyState = $getEmptyState())
                {{ $emptyState }}
            @else
                <x-filament::empty-state
                    :icon="$getEmptyStateIcon()"
                    :icon-color="$getEmptyStateIconColor()"
                    class="fi-converse-conversation-thread-empty-state"
                >
                    <x-slot name="heading">
                        {{ $getEmptyStateHeading() }}
                    </x-slot>
                    <x-slot name="description">
                        {{ $getEmptyStateDescription() }}
                    </x-slot>
                </x-filament::empty-state>
            @endif
        @endif

        <div class="fi-converse-conversation-thread-messages-content-footer">
            @if ($shouldShowTypingIndicator())
                <div
                    x-cloak
                    x-show="areOtherUsersTyping(@js($conversationKey))"
                    class="fi-converse-conversation-thread-messages-users-typing-loading-indicator"
                >
                    <div
                        class="fi-converse-conversation-thread-typing-dots-container"
                    >
                        <div
                            class="fi-converse-conversation-thread-typing-dot"
                        ></div>
                        <div
                            class="fi-converse-conversation-thread-typing-dot"
                        ></div>
                        <div
                            class="fi-converse-conversation-thread-typing-dot"
                        ></div>
                    </div>
                    <div
                        x-text="getTypingUsersMessage(@js($conversationKey))"
                        class="fi-converse-conversation-thread-typing-dots-container"
                    ></div>
                </div>
            @endif
        </div>

        <div
            x-ref="conversationThreadContentEndMarker"
            aria-hidden="true"
        ></div>
    </div>

    @if ($hasConversation)
        <div
            class="fi-converse-conversation-thread-footer-wrapper"
            x-ref="conversationThreadFooter"
        >
            {{ $getChildSchema() }}
        </div>
    @endif
</div>
