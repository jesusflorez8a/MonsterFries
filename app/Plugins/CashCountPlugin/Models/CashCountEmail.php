<?php

namespace App\Plugins\CashCountPlugin\Models;

use CodeIgniter\Model;

/**
 * Cash counts waiting to be emailed, one row per cash-up; the row goes away once it is sent.
 */
class CashCountEmail extends Model
{
    private const RETRY_MINUTES = 5;
    private const MAX_RETRY_MINUTES = 30;
    private const KEEP_DAYS = 7;

    protected $table            = 'cash_count_emails';
    protected $primaryKey       = 'cashup_id';
    protected $useAutoIncrement = false;
    protected $returnType       = 'array';
    protected $allowedFields    = ['cashup_id', 'attempts', 'queued_at', 'next_attempt_at'];

    /**
     * Minutes to wait before trying again: a little longer each time, so a long outage does not fill the log.
     */
    public static function retryDelay(int $attempts): int
    {
        return min(self::MAX_RETRY_MINUTES, self::RETRY_MINUTES * max(1, $attempts));
    }

    /**
     * The first retry is left for later, because whoever queues the email tries to send it right away.
     */
    public function enqueue(int $cashupId): bool
    {
        return (bool) $this->replace([
            'cashup_id'       => $cashupId,
            'attempts'        => 0,
            'queued_at'       => date('Y-m-d H:i:s'),
            'next_attempt_at' => $this->minutesFromNow(self::retryDelay(0)),
        ]);
    }

    public function isPending(int $cashupId): bool
    {
        return $this->find($cashupId) !== null;
    }

    /**
     * @return list<array{cashup_id: int, attempts: int}>
     */
    public function due(): array
    {
        $rows = $this->where('next_attempt_at <=', date('Y-m-d H:i:s'))
            ->orderBy('next_attempt_at')
            ->findAll();

        return array_map(static fn (array $row): array => [
            'cashup_id' => (int) $row['cashup_id'],
            'attempts'  => (int) $row['attempts'],
        ], $rows);
    }

    public function postpone(int $cashupId, int $attempts): bool
    {
        return $this->update($cashupId, [
            'attempts'        => $attempts,
            'next_attempt_at' => $this->minutesFromNow(self::retryDelay($attempts)),
        ]);
    }

    /**
     * Gives up on emails that could not be sent for days, as when the mail settings are wrong.
     */
    public function dropExpired(): void
    {
        $this->where('queued_at <', date('Y-m-d H:i:s', strtotime('-' . self::KEEP_DAYS . ' days')))->delete();
    }

    private function minutesFromNow(int $minutes): string
    {
        return date('Y-m-d H:i:s', time() + $minutes * 60);
    }
}
