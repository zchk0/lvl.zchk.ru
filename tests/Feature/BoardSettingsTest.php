<?php

namespace Tests\Feature;

use App\Livewire\GoalsBoard;
use App\Models\Board;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class BoardSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Board $board;

    protected function setUp(): void
    {
        parent::setUp();

        $this->board = Board::query()->firstOrFail();
        $this->withSession(['board_id' => $this->board->id]);
    }

    public function test_existing_board_receives_an_encrypted_key_hidden_from_serialization(): void
    {
        $key = $this->board->api_key;

        $this->assertMatchesRegularExpression('/^lvl_[a-zA-Z0-9]{64}$/', $key);
        $this->assertNotSame($key, DB::table('boards')->where('id', $this->board->id)->value('api_key'));
        $this->assertArrayNotHasKey('api_key', $this->board->toArray());
    }

    public function test_public_font_sizes_are_independent_and_can_be_reset(): void
    {
        $this->board->goals()->create([
            'title' => 'Example', 'description' => 'Details', 'target_amount' => 100,
            'is_public' => true, 'public_token' => 'fontTest',
        ]);
        $other = Board::create(['name' => 'Other', 'pin_code' => '9876']);
        $settings = Livewire::test(GoalsBoard::class)
            ->call('openBoardSettings')
            ->assertSee('Публичная карточка')
            ->call('setPublicFontSize', 'mobile', 'title', '20')
            ->call('setPublicFontSize', 'mobile', 'description', '14')
            ->call('setPublicFontSize', 'tablet', 'title', '28')
            ->call('setPublicFontSize', 'tablet', 'description', '18')
            ->call('setPublicFontSize', 'desktop', 'title', '36')
            ->call('setPublicFontSize', 'desktop', 'description', '22');

        $this->get('/share/fontTest')->assertOk()
            ->assertSeeInOrder([
                'min-width: 0px', 'font-size: 20px;', 'font-size: 14px;',
                'min-width: 651px', 'font-size: 28px;', 'font-size: 18px;',
                'min-width: 1000px', 'font-size: 36px;', 'font-size: 22px;',
            ]);
        $this->assertNull($other->refresh()->public_title_size);
        $this->assertNull($other->public_description_size);

        $settings->call('setPublicFontSize', 'desktop', 'title', 'auto');
        $this->get('/share/fontTest')->assertSeeInOrder([
            'min-width: 651px', 'font-size: 28px;', 'min-width: 1000px',
            'clamp(26px, 4vw, 40px)', 'font-size: 22px;',
        ]);
        $settings->call('setPublicFontSize', 'desktop', 'description', '99')->assertStatus(422);
        $this->assertEquals(22, $this->board->refresh()->public_description_size);
    }

    public function test_new_boards_automatically_receive_distinct_keys(): void
    {
        $other = Board::create(['name' => 'Other board', 'pin_code' => '9876']);

        $this->assertMatchesRegularExpression('/^lvl_[a-zA-Z0-9]{64}$/', $other->fresh()->api_key);
        $this->assertNotSame($this->board->api_key, $other->api_key);
    }

    public function test_key_is_only_rendered_in_settings_for_the_current_board(): void
    {
        $other = Board::create(['name' => 'Other board', 'pin_code' => '9876']);

        Livewire::test(GoalsBoard::class)
            ->assertDontSee($this->board->api_key)
            ->assertDontSee($other->api_key)
            ->call('openBoardSettings')
            ->assertSet('showBoardSettingsModal', true)
            ->assertSee($this->board->api_key)
            ->assertDontSee($other->api_key)
            ->call('closeBoardSettings')
            ->assertSet('showBoardSettingsModal', false)
            ->assertDontSee($this->board->api_key);
    }

    public function test_reset_replaces_only_the_current_boards_key_and_persists_it(): void
    {
        $originalKey = $this->board->api_key;
        $other = Board::create(['name' => 'Other board', 'pin_code' => '9876']);
        $otherKey = $other->api_key;

        $component = Livewire::test(GoalsBoard::class)
            ->call('openBoardSettings')
            ->call('resetBoardApiKey')
            ->assertDispatched('board-api-key-reset')
            ->assertDontSee($originalKey);

        $newKey = $this->board->fresh()->api_key;
        $this->assertNotSame($originalKey, $newKey);
        $this->assertMatchesRegularExpression('/^lvl_[a-zA-Z0-9]{64}$/', $newKey);
        $this->assertSame($otherKey, $other->fresh()->api_key);

        $component->assertSee($newKey)
            ->call('closeBoardSettings')
            ->call('openBoardSettings')
            ->assertSee($newKey);

        $this->assertSame($newKey, $this->board->fresh()->api_key);
    }

    public function test_settings_follow_the_board_selected_in_the_session(): void
    {
        $other = Board::create(['name' => 'Other board', 'pin_code' => '9876']);
        $this->withSession(['board_id' => $other->id]);

        Livewire::test(GoalsBoard::class)
            ->call('openBoardSettings')
            ->assertSee($other->api_key)
            ->assertDontSee($this->board->api_key);
    }
}
