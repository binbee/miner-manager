<?php

namespace Tests\Feature;

use App\Models\Miner;
use App\Models\PoolAuditLog;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MinerTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGINAL_POOL_URL = 'stratum+tcp://pool.example.com:3333';

    private function createMinerFor(User $user): Miner
    {
        return $user->miners()->create([
            'name' => 'Rig 1',
            'ip_address' => '10.0.0.5',
            'pool_url' => self::ORIGINAL_POOL_URL,
            'worker_name' => 'worker1',
        ]);
    }

    private function poolUrlFor(Miner $miner): string
    {
        return "/miners/{$miner->id}/pool";
    }

    public function test_non_owner_cannot_change_pool_url_with_valid_url(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $miner = $this->createMinerFor($owner);

        $response = $this
            ->actingAs($intruder)
            ->patch($this->poolUrlFor($miner), ['pool_url' => 'stratum+ssl://attacker.example.com:443']);

        $response->assertForbidden();
        $this->assertSame(self::ORIGINAL_POOL_URL, $miner->fresh()->pool_url);
        $this->assertSame(0, PoolAuditLog::count());
    }

    public function test_non_owner_gets_403_not_validation_errors_with_invalid_url(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $miner = $this->createMinerFor($owner);

        $response = $this
            ->actingAs($intruder)
            ->patch($this->poolUrlFor($miner), ['pool_url' => 'not a pool url']);

        $response->assertForbidden();
        $response->assertSessionDoesntHaveErrors();
        $this->assertSame(self::ORIGINAL_POOL_URL, $miner->fresh()->pool_url);
    }

    public function test_owner_can_change_pool_url_and_one_audit_row_is_written(): void
    {
        $owner = User::factory()->create();
        $miner = $this->createMinerFor($owner);

        $response = $this
            ->actingAs($owner)
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->patch($this->poolUrlFor($miner), ['pool_url' => 'stratum+ssl://new.pool.example.com:443']);

        $response->assertSessionHasNoErrors()->assertRedirect('/miners');
        $this->assertSame('stratum+ssl://new.pool.example.com:443', $miner->fresh()->pool_url);

        $auditLog = PoolAuditLog::sole();
        $this->assertSame($owner->id, (int) $auditLog->user_id);
        $this->assertSame($miner->id, (int) $auditLog->miner_id);
        $this->assertSame(self::ORIGINAL_POOL_URL, $auditLog->old_value);
        $this->assertSame('stratum+ssl://new.pool.example.com:443', $auditLog->new_value);
        $this->assertSame('203.0.113.9', $auditLog->ip_address);
        $this->assertNotNull($auditLog->created_at);
    }

    public function test_pool_update_changes_only_pool_url(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $miner = $this->createMinerFor($owner);

        $this->actingAs($owner)->patch($this->poolUrlFor($miner), [
            'pool_url' => 'stratum+ssl://new.pool.example.com:443',
            'name' => 'Renamed',
            'ip_address' => '9.9.9.9',
            'worker_name' => 'hijacked',
            'user_id' => $otherUser->id,
        ])->assertRedirect('/miners');

        $miner->refresh();
        $this->assertSame('stratum+ssl://new.pool.example.com:443', $miner->pool_url);
        $this->assertSame('Rig 1', $miner->name);
        $this->assertSame('10.0.0.5', $miner->ip_address);
        $this->assertSame('worker1', $miner->worker_name);
        $this->assertSame($owner->id, (int) $miner->user_id);
    }

    public function test_saving_the_same_pool_url_writes_no_audit_row(): void
    {
        $owner = User::factory()->create();
        $miner = $this->createMinerFor($owner);

        $this->actingAs($owner)
            ->patch($this->poolUrlFor($miner), ['pool_url' => self::ORIGINAL_POOL_URL])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/miners');

        $this->assertSame(0, PoolAuditLog::count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidPoolUrls(): array
    {
        return [
            'http scheme' => ['http://pool.example.com:3333'],
            'no port' => ['stratum+tcp://pool.example.com'],
            'port out of range' => ['stratum+tcp://pool.example.com:99999'],
            'space in host' => ['stratum+tcp://pool example.com:3333'],
            'trailing newline' => ["stratum+tcp://pool.example.com:3333\n"],
            'credentials in url' => ['stratum+tcp://user:pass@pool.example.com:3333'],
        ];
    }

    #[DataProvider('invalidPoolUrls')]
    public function test_invalid_pool_urls_are_rejected(string $invalidPoolUrl): void
    {
        $owner = User::factory()->create();
        $miner = $this->createMinerFor($owner);

        // Laravel trims input by default, which would hide the trailing-newline case from the
        // rule. Turn that off so the rule itself is tested against the raw value.
        $this->withoutMiddleware([TrimStrings::class, ConvertEmptyStringsToNull::class]);

        $this->actingAs($owner)
            ->patch($this->poolUrlFor($miner), ['pool_url' => $invalidPoolUrl])
            ->assertSessionHasErrors('pool_url');

        $this->assertSame(self::ORIGINAL_POOL_URL, $miner->fresh()->pool_url);
        $this->assertSame(0, PoolAuditLog::count());
    }

    public function test_store_ignores_user_id_from_the_request(): void
    {
        $user = User::factory()->create();
        $victim = User::factory()->create();

        $this->actingAs($user)->post('/miners', [
            'name' => 'Rig 1',
            'ip_address' => '10.0.0.5',
            'pool_url' => self::ORIGINAL_POOL_URL,
            'worker_name' => 'worker1',
            'user_id' => $victim->id,
        ])->assertSessionHasNoErrors()->assertRedirect('/miners');

        $miner = Miner::sole();
        $this->assertSame($user->id, (int) $miner->user_id);
        $this->assertSame(0, $victim->miners()->count());
    }

    public function test_eleventh_pool_update_within_a_minute_returns_429(): void
    {
        $owner = User::factory()->create();
        $miner = $this->createMinerFor($owner);

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->actingAs($owner)
                ->patch($this->poolUrlFor($miner), ['pool_url' => "stratum+tcp://pool{$attempt}.example.com:3333"])
                ->assertRedirect('/miners');
        }

        $this->actingAs($owner)
            ->patch($this->poolUrlFor($miner), ['pool_url' => 'stratum+tcp://pool11.example.com:3333'])
            ->assertStatus(429);

        $this->assertSame('stratum+tcp://pool10.example.com:3333', $miner->fresh()->pool_url);
    }
}
