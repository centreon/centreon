<?php

declare(strict_types=1);

namespace Tests\App\Upgrade\Infrastructure\Lock;

use App\Upgrade\Infrastructure\Lock\SymfonyUpdateLocker;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

final class SymfonyUpdateLockerTest extends TestCase
{
    public function testWebReservationFencesOtherCallersBetweenHttpRequests(): void
    {
        $directory = sys_get_temp_dir() . '/centreon-update-' . bin2hex(random_bytes(8));
        $filesystem = new Filesystem();
        $filesystem->mkdir($directory . '/installs', 0700);
        $factory = new LockFactory(new InMemoryStore());
        $web = new SymfonyUpdateLocker($factory, $directory);
        $other = new SymfonyUpdateLocker($factory, $directory);

        try {
            self::assertTrue($web->lockForWeb('first'));
            $web->unlock();
            self::assertFalse($other->lock());
            self::assertFalse($other->lockForWeb('second'));
            $other->releaseWebReservation('second');
            self::assertFalse($other->lock());
            self::assertTrue($web->lockForWeb('first'));
            $web->releaseWebReservation('first');
            $web->unlock();
            self::assertTrue($other->lock());
            $other->unlock();
            $filesystem->dumpFile($directory . '/installs/.web-installing', 'install');
            self::assertFalse($other->lock());
        } finally {
            $filesystem->remove($directory);
        }
    }
}
