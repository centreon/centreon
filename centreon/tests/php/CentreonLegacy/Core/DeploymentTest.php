<?php

declare(strict_types=1);

use CentreonLegacy\Core\Install\Deployment;
use CentreonLegacy\Core\Install\DeploymentForms;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Pimple\Container;
use Symfony\Component\Filesystem\Filesystem;

final class DeploymentTest extends TestCase
{
    private string $directory;
    private Deployment $deployment;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/centreon-setup-test-' . bin2hex(random_bytes(8));
        $this->deployment = new Deployment($this->directory);
    }

    protected function tearDown(): void
    {
        unset($this->deployment);
        foreach (glob($this->directory . '/*') as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    public function testOpeningAStartedInstallationPreservesItsModeAndStep(): void
    {
        $config = $this->directory . '/centreon.conf.php';
        $state = $this->deployment->start($this->directory, $config);
        self::assertSame('install', $state['mode']);
        self::assertSame('welcome', $state['step']);
        Deployment::move($state, 1);
        $this->deployment->save($state);
        touch($config);
        self::assertSame($state, $this->deployment->start($this->directory, $config));
    }

    public function testCorruptStateFailsClosed(): void
    {
        file_put_contents($this->directory . '/state.json', '{');
        $this->expectException(JsonException::class);
        $this->deployment->read('state');
    }

    public function testEditingDatabaseWithVaultReturnsToReviewAfterVault(): void
    {
        $this->deployment->start($this->directory, $this->directory . '/centreon.conf.php');
        $state = $this->deployment->read('state');
        $state['step'] = 'database';
        $state['editing'] = $state['vault'] = true;
        Deployment::move($state, 1);
        self::assertSame('vault', $state['step']);
        Deployment::move($state, 1);
        self::assertSame('review', $state['step']);
        self::assertFalse($state['editing']);
        Deployment::move($state, -1);
        self::assertSame('vault', $state['step']);
    }

    public function testUpgradeHasNoInstallationStepsAndRevisionPersists(): void
    {
        $this->deployment->start($this->directory, __FILE__);
        $state = $this->deployment->read('state');
        self::assertSame(['welcome', 'checks', 'review', 'execute', 'done'], Deployment::route($state));
        Deployment::move($state, 1);
        $this->deployment->save($state);
        self::assertSame(1, $this->deployment->read('state')['revision']);
        Deployment::move($state, -1);
        self::assertSame('welcome', $state['step']);
    }

    public function testReadOnlyReceiptCanBeReadDuringAnOperation(): void
    {
        $this->deployment->start($this->directory, __FILE__);
        $state = $this->deployment->read('state');
        $state['operations']['upgrade'] = 'running';
        $this->deployment->save($state);
        $reader = new Deployment($this->directory, true);
        self::assertTrue($reader->writerActive());
        self::assertSame($state, $reader->read('state'));
        $this->expectException(RuntimeException::class);
        $reader->write('state', []);
    }

    public function testOpeningANewPackageAfterCompletionStartsAnUpgrade(): void
    {
        $state = $this->deployment->start($this->directory, $this->directory . '/centreon.conf.php');
        $state['step'] = 'done';
        $this->deployment->save($state);
        $new = $this->deployment->start($this->directory, __FILE__);
        self::assertSame('upgrade', $new['mode']);
        self::assertSame('welcome', $new['step']);
        self::assertNotSame($state['id'], $new['id']);
    }

    #[RunInSeparateProcess]
    public function testMalformedAndMissingFieldsNeverReachTheLegacyOperation(): void
    {
        define('CENTREON_DEPLOYMENT_DIR', $this->directory);
        $forms = new DeploymentForms(new Container(['filesystem' => new Filesystem()]), $this->directory);
        $errors = $forms->validate('admin', ['firstname' => ['file'], 'lastname' => "two\nlines"], false);

        self::assertArrayHasKey('firstname', $errors);
        self::assertArrayHasKey('lastname', $errors);
        self::assertArrayHasKey('admin_password', $errors);
        self::assertArrayHasKey('email', $errors);
        self::assertFileDoesNotExist($this->directory . '/admin.json');
    }

    #[RunInSeparateProcess]
    public function testSavedSecretsAreNeverReturnedAsFormValues(): void
    {
        define('CENTREON_DEPLOYMENT_DIR', $this->directory);
        $this->deployment->write('database', ['address' => 'sql.internal', 'root_password' => 'private', 'db_password' => 'private']);
        $forms = new DeploymentForms(new Container(['filesystem' => new Filesystem()]), $this->directory);
        $fields = $forms->fields('database');

        self::assertSame('sql.internal', $fields['address']['value']);
        self::assertSame('', $fields['root_password']['value']);
        self::assertSame('', $fields['db_password']['value']);
        self::assertStringNotContainsString('private', json_encode($fields, JSON_THROW_ON_ERROR));
    }

    #[RunInSeparateProcess]
    public function testDatabaseFormDefaultsToNextAndBackOmitsCredentials(): void
    {
        define('CENTREON_DEPLOYMENT_DIR', $this->directory);
        $state = $this->deployment->start($this->directory, $this->directory . '/centreon.conf.php');
        $state['step'] = $step = 'database';
        $fields = (new DeploymentForms(new Container(['filesystem' => new Filesystem()]), $this->directory))->fields($step);
        $_SESSION['csrf'] = 'test-token';
        $submitted = $errors = [];
        $observedVersion = null;
        $vaultAvailable = false;

        ob_start();
        try {
            require dirname(__DIR__, 4) . '/src/CentreonLegacy/Core/Install/deployment-view.php';
            $page = \Dom\HTMLDocument::createFromString(ob_get_contents());
        } finally {
            ob_end_clean();
        }

        $form = $page->querySelector('#deployment');
        self::assertSame('next', $form->querySelector('button:not([form])')->getAttribute('value'));
        $back = $page->getElementById($form->querySelector('button[value="back"]')->getAttribute('form'));
        self::assertSame('post', $back->getAttribute('method'));
        self::assertSame('test-token', $back->querySelector('input[name="csrf"]')->getAttribute('value'));
        self::assertSame((string) $state['revision'], $back->querySelector('input[name="revision"]')->getAttribute('value'));
        self::assertNull($back->querySelector('input[type="password"]'));
    }

    public function testWorldReadableCredentialDirectoryIsRefused(): void
    {
        chmod($this->directory, 0755);
        clearstatcache();
        $this->expectException(RuntimeException::class);
        new Deployment($this->directory, true);
    }

    public function testOperatorCanReleaseAnInterruptedUpgradeWithoutRepeatingIt(): void
    {
        $filesystem = new Filesystem();
        $private = $this->directory . '/deployment';
        $archives = $this->directory . '/installs';
        try {
            $deployment = new Deployment($private);
            $deployment->start($this->directory, __FILE__);
            $state = $deployment->read('state');
            $state['operations']['version:2.0'] = 'running';
            $deployment->save($state);
            $filesystem->dumpFile($archives . '/.web-updating', $state['id']);
            $deployment->releaseInterruptedUpdate();
            self::assertFileDoesNotExist($archives . '/.web-updating');
            self::assertSame('failed', $deployment->read('state')['operations']['version:2.0']);
        } finally {
            unset($deployment);
            $filesystem->remove([$private, $archives]);
        }
    }

}
