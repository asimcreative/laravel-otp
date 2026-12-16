<?php

declare(strict_types=1);

namespace AsimCreative\Otp\Console;

use AsimCreative\Otp\OtpService;
use Illuminate\Console\Command;

final class PruneCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'otp:prune {--hours=24 : Keep records that expired or were used within this many hours}';

    /**
     * @var string
     */
    protected $description = 'Delete expired and used one-time passcodes';

    public function handle(OtpService $otp): int
    {
        $hours = (int) $this->option('hours');

        if ($hours < 0) {
            $this->error('The --hours option cannot be negative.');

            return self::INVALID;
        }

        $deleted = $otp->prune($hours);

        $this->info(sprintf('Deleted %d one-time passcode record%s.', $deleted, $deleted === 1 ? '' : 's'));

        return self::SUCCESS;
    }
}
