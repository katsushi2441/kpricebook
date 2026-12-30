<?php

namespace Tests\Feature;

use App\Filament\Resources\Proposals\Pages\ListProposals;
use App\Models\Listing;
use App\Models\Maker;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Proposal;
use App\Models\User;
use App\Services\Checker;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use Tests\TestCase;

class ProposalTest extends TestCase
{
    use RefreshDatabase;

    private Maker $m;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('admin');
        config(['kpricebook.admin_emails' => ['a@example.com']]);
        $this->actingAs(User::factory()->create(['email' => 'a@example.com']));
        // 仕切 6,000円 → 式の売価 7,200円・下限 (6000+500)/0.9 = 7,223円
        $this->m = Maker::create(['name' => '架空工具', 'code' => 'KKG', 'mult' => 1.2, 'ship_cost' => 500, 'min_margin' => 0.1, 'default_rate' => 0.6]);
        $pl = PriceList::create(['maker_id' => $this->m->id, 'title' => '架空', 'effective_on' => '2026-01-01', 'item_count' => 1]);
        PriceListItem::create(['price_list_id' => $pl->id, 'maker_id' => $this->m->id, 'code' => 'A1', 'name' => '工具箱', 'list_price' => 10000, 'cost' => 6000]);
    }

    private function draft(array $r = []): Proposal
    {
        return Proposal::create($r + ['maker_id' => $this->m->id, 'code' => 'A1', 'name' => '工具箱', 'kind' => 'reprice', 'proposed_price' => 7200,
            'cost' => 6000, 'list_price' => 10000, 'reason' => '元の理由', 'status' => 'draft', 'created_by' => '点検']);
    }

    private function listing(int $price, $synced): void
    {
        Listing::updateOrCreate(['maker_id' => $this->m->id, 'code' => 'A1'], ['name' => '工具箱', 'price' => $price, 'synced_at' => $synced]);
    }

    private function drafts(): Collection
    {
        Checker::run($this->m);
        return Proposal::where('status', 'draft')->get();
    }

    public function test_a_changed_price_below_the_floor_is_stopped(): void
    {
        $p = $this->draft();
        Livewire::test(ListProposals::class)->callTableAction('approve', $p, ['proposed_price' => 7000])->assertHasTableActionErrors(['proposed_price']);
        $this->assertSame(['draft', 7200], [$p->fresh()->status, $p->fresh()->proposed_price]);
    }

    public function test_a_person_can_still_choose_it_after_checking(): void
    {
        $p = $this->draft();
        Livewire::test(ListProposals::class)->callTableAction('approve', $p, ['proposed_price' => 7000, 'below_ok' => true])->assertHasNoTableActionErrors();
        $this->assertSame(['approved', 7000], [$p->fresh()->status, $p->fresh()->proposed_price]);
        $this->assertStringContainsString('7,223円 を下回ることを確かめて承認', $p->fresh()->reason);
    }

    public function test_the_formula_price_is_approved_as_it_is(): void
    {
        $p = $this->draft();
        Livewire::test(ListProposals::class)->callTableAction('approve', $p, ['proposed_price' => 7200])->assertHasNoTableActionErrors();
        $this->assertSame(['approved', '元の理由'], [$p->fresh()->status, $p->fresh()->reason]);
    }

    public function test_hide_list_follows_the_new_price(): void
    {
        $p = $this->draft();
        Livewire::test(ListProposals::class)->callTableAction('approve', $p, ['proposed_price' => 9500])->assertHasNoTableActionErrors();
        $this->assertTrue($p->fresh()->hide_list);   // 9,500 × 1.1 は定価 10,000円 以上
        $this->assertStringContainsString('7,200円 から 9,500円 に変更', $p->fresh()->reason);
    }

    public function test_a_proposal_without_a_price_can_be_approved(): void
    {
        $p = $this->draft(['kind' => 'discontinued', 'proposed_price' => null, 'cost' => null]);
        Livewire::test(ListProposals::class)->callTableAction('approve', $p)->assertHasNoTableActionErrors();
        $this->assertSame('approved', $p->fresh()->status);
    }

    public function test_bulk_approval_leaves_the_low_ones(): void
    {
        $ok = $this->draft();
        $low = $this->draft(['code' => 'A2', 'kind' => 'ai', 'proposed_price' => 6500]);
        Livewire::test(ListProposals::class)->callTableBulkAction('approve_all', [$ok, $low]);
        $this->assertSame(['approved', 'draft'], [$ok->fresh()->status, $low->fresh()->status]);
    }

    public function test_an_exported_proposal_comes_back_only_when_it_was_not_applied(): void
    {
        $this->listing(6000, now()->subDays(2));
        $p = $this->drafts()->sole();
        $p->forceFill(['status' => 'exported', 'exported_at' => now()->subDay()])->save();
        $this->assertCount(0, $this->drafts());                                    // 掲載を読み直す前は出さない
        $this->listing(6000, now());
        $this->assertStringContainsString('反映し忘れの疑い', $this->drafts()->sole()->reason);   // 読み直しても古い値段のまま
        $this->listing(7200, now());
        $this->assertCount(0, $this->drafts());                                    // 直っていれば出さない
    }

    public function test_rejected_and_waiting_ones_do_not_come_back(): void
    {
        $this->listing(6000, now());
        $p = $this->drafts()->sole();
        $p->forceFill(['status' => 'approved', 'proposed_price' => 7500])->save();   // 値段を直して承認し、書き出し待ち
        $this->assertCount(0, $this->drafts());
        $p->forceFill(['status' => 'rejected', 'proposed_price' => 7200])->save();
        $this->assertCount(0, $this->drafts());
    }
}
