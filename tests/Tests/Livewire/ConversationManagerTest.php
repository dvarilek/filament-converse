<?php

declare(strict_types=1);

use Carbon\Carbon;
use Dvarilek\FilamentConverse\Actions\CreateConversation;
use Dvarilek\FilamentConverse\Livewire\ConversationManager;
use Dvarilek\FilamentConverse\Models\ConversationParticipation;
use Dvarilek\FilamentConverse\Schemas\Components\ConversationList;
use Dvarilek\FilamentConverse\Schemas\Components\ConversationSchema;
use Dvarilek\FilamentConverse\Schemas\Components\ConversationThread;
use Dvarilek\FilamentConverse\Tests\Models\User;

use function Pest\Livewire\livewire;

describe('active conversation', function () {
    test('search does not affect the active conversation', function () {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->actingAs($owner);

        $conversation = app(CreateConversation::class)->handle($owner, $otherUser);

        $livewire = livewire(ConversationManager::class)
            ->set('conversationListSearch', 'This should not affect the active conversation');

        expect($livewire->instance())
            ->conversations->toHaveCount(0)
            ->getActiveConversation()->getKey()->toBe($conversation->getKey());
    });

    test('can configure conversation schema contents', function () {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->actingAs($owner);

        app(CreateConversation::class)->handle($owner, $otherUser);

        livewire(ConversationManager::class, [
            'conversationSchemaConfiguration' => TestConfiguration::class,
        ])
            ->assertSeeText('Conversation list custom heading')
            ->assertSeeText('Conversation thread custom empty state');
    });

    test('can persist active conversation in session', function () {
        Carbon::setTestNow();

        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->actingAs($owner);

        $penultimateConversation = app(CreateConversation::class)->handle($owner, $otherUser);

        Carbon::setTestNow(now()->addMinutes(5));

        $latestConversation = app(CreateConversation::class)->handle($owner, $otherUser);

        livewire(ConversationManager::class)
            ->assertSet('activeConversationKey', $latestConversation->getKey())
            ->call('updateActiveConversation', $penultimateConversation->getKey());

        livewire(ConversationManager::class)
            ->assertSet('activeConversationKey', $latestConversation->getKey());

        $firstLivewireWithConfiguration = livewire(ConversationManager::class, [
            'conversationSchemaConfiguration' => SessionConfiguration::class,
        ])
            ->assertSet('activeConversationKey', $latestConversation->getKey())
            ->call('updateActiveConversation', $penultimateConversation->getKey());

        $secondLivewireWithConfiguration = livewire(ConversationManager::class, [
            'conversationSchemaConfiguration' => SessionConfiguration::class,
        ])
            ->assertSet('activeConversationKey', $penultimateConversation->getKey());

        expect($firstLivewireWithConfiguration->instance()->getActiveConversationSessionKey())
            ->toBe($secondLivewireWithConfiguration->instance()->getActiveConversationSessionKey());
    });

    test('can retrieve authenticated user participation belonging to an active conversation', function () {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->actingAs($owner);

        $conversation = app(CreateConversation::class)->handle($owner, $otherUser);

        /* @var ConversationManager $livewire */
        $livewire = livewire(ConversationManager::class)->instance();

        expect($livewire->getActiveConversationAuthenticatedUserParticipation())
            ->toBeInstanceOf(ConversationParticipation::class)
            ->getKey()->toBeIn($conversation->participations->pluck((new ConversationParticipation)->getKeyName()))
            ->participant_id->toBe($owner->getKey());
    });
});

class TestConfiguration
{
    public static function configure(ConversationSchema $schema): ConversationSchema
    {
        return $schema
            ->conversationList(fn (ConversationList $conversationList) => $conversationList->heading('Conversation list custom heading'))
            ->conversationThread(fn (ConversationThread $conversationThread) => $conversationThread->emptyStateHeading('Conversation thread custom empty state'));
    }
}

class SessionConfiguration
{
    public static function configure(ConversationSchema $schema): ConversationSchema
    {
        return $schema
            ->conversationThread(
                static fn (ConversationThread $conversationThread) => $conversationThread
                    ->persistActiveConversationInSession()
            );
    }
}
