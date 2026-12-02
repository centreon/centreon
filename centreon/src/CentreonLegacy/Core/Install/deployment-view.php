<?php

use CentreonLegacy\Core\Install\Deployment;

$language = 'en';
if (class_exists(Locale::class)) {
    require_once dirname(__DIR__, 4) . '/www/class/centreonLang.class.php';
    $translator = new CentreonLang(dirname(__DIR__, 4) . '/');
    $translator->bindLang();
    $language = substr($translator->getLang(), 0, 2);
}
$escape = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$labels = [
    'error' => _('Centreon Setup'), 'welcome' => _('Welcome'), 'checks' => _('Prerequisites'),
    'engine' => _('Monitoring Engine'), 'broker' => _('Centreon Broker'), 'admin' => _('Administrator'),
    'database' => _('Databases'), 'vault' => _('Vault'), 'review' => _('Review configuration'),
    'execute' => _('Deployment progress'), 'extensions' => _('Extensions'), 'finish' => _('Finalization'),
    'done' => _('Deployment complete'),
];
$operationLabels = array_map('_', Deployment::UPDATE_STEPS);
$statusLabels = ['running' => _('Running'), 'completed' => _('Completed'), 'failure' => _('Failed')];
$displayOperation = static function (string $name) use ($operationLabels): string {
    [$version, $key] = array_pad(explode(' / ', $name, 2), 2, '');
    return $version . ' / ' . ($operationLabels[$key] ?? $key);
};
$isUpgrade = ($state['mode'] ?? '') === 'upgrade';
$route = $step === 'error' ? [] : Deployment::route($state);
$canGoBack = in_array($step, ['checks', 'engine', 'broker', 'admin', 'database', 'vault', 'review'], true);
$title = $isUpgrade ? _('Platform update') : _('Centreon Setup');
$operations = Deployment::operations($state ?? []);
$blocked = in_array('running', $state['operations'] ?? [], true) || in_array('failed', $state['operations'] ?? [], true);
?>
<!doctype html>
<html lang="<?= $escape($language) ?>" data-running="<?= $escape(_('Running')) ?>" data-completed="<?= $escape(_('Completed')) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= $escape($labels[$step] . ' · ' . $title) ?></title>
    <link rel="icon" href="img/favicon.ico">
    <link rel="stylesheet" href="Themes/Generic-theme/deployment.css">
    <script defer src="include/common/javascript/deployment.js"></script>
</head>
<body>
<header><img src="img/logo-centreon-colors.svg" alt="Centreon"><span><?= $escape($title) ?></span></header>
<main>
<?php if ($route !== []): ?>
<aside aria-label="<?= $escape(_('Deployment steps')) ?>"><ol>
<?php foreach ($route as $index => $item): ?>
    <li <?= $item === $step ? 'aria-current="step"' : '' ?> class="<?= $index < array_search($step, $route, true) ? 'past' : '' ?>">
        <span aria-hidden="true"><?= $index < array_search($step, $route, true) ? '✓' : $index + 1 ?></span>
        <?= $escape($labels[$item]) ?>
    </li>
<?php endforeach; ?>
</ol></aside>
<?php endif; ?>
<section>
<?php if ($route !== []): ?><p class="eyebrow"><?= $escape(sprintf(_('Step %d of %d'), array_search($step, $route, true) + 1, count($route))) ?></p><?php endif; ?>
<h1><?= $escape($labels[$step]) ?></h1>
<?php if ($observedVersion !== null): ?><p><?= $escape(_('Installed version') . ' · ' . $observedVersion) ?></p><?php endif; ?>
<?php if ($errors !== []): ?><div role="alert"><?= $escape(_($errors['_'] ?? 'Check the highlighted fields.')) ?></div><?php endif; ?>
<?php if ($step !== 'error'): ?>
<?php if ($canGoBack): ?>
<form method="post" action="deployment.php" id="deployment-back">
<input type="hidden" name="csrf" value="<?= $escape($_SESSION['csrf']) ?>">
<input type="hidden" name="revision" value="<?= $escape($state['revision']) ?>">
</form>
<?php endif; ?>
<form method="post" action="deployment.php" id="deployment">
<input type="hidden" name="csrf" value="<?= $escape($_SESSION['csrf']) ?>">
<input type="hidden" name="revision" value="<?= $escape($state['revision'] ?? 0) ?>">
<?php if ($step === 'welcome'): ?>
<p><?= $escape($isUpgrade ? _('Check this server and review the installed and target versions before starting the update.')
    : _('Configure the monitoring engine, broker, administrator and databases. You can review these settings before installation starts.')) ?></p>
<?php elseif ($step === 'checks'): ?>
<ul class="results"><?php foreach ($checks as $name => $ok): ?>
<li><span><?= $escape($name) ?></span><b class="<?= $ok ? 'good' : 'bad' ?>"><?= $escape($ok ? _('Available') : _('Missing')) ?></b></li>
<?php endforeach; ?></ul>
<?php elseif ($fields !== []): ?>
<?php if ($step === 'admin'): ?><p><?= $escape(_('The administrator will sign in as admin.')) ?></p>
<p><?= $escape(_('Use at least 12 characters with uppercase, lowercase, a digit and one of @$!%*?&.')) ?></p><?php endif; ?>
<?php if ($state['editing'] && in_array($step, ['database', 'admin', 'vault'], true)): ?>
<p><?= $escape(_('Re-enter the credentials to save changes, or go back to keep the current settings.')) ?></p>
<?php endif; ?>
<?php foreach ($fields as $name => $field):
    $value = $field['type'] === 'password' ? '' : ($submitted[$name] ?? $field['value']);
?>
<div class="field"><label for="<?= $escape($name) ?>"><?= $escape(_($field['label'])) ?><?= $field['required'] ? ' *' : '' ?></label>
<input id="<?= $escape($name) ?>" name="fields[<?= $escape($name) ?>]" type="<?= $escape($field['type']) ?>"
    value="<?= $escape(is_string($value) ? $value : '') ?>" <?= $field['required'] ? 'required' : '' ?>
    <?= $field['type'] === 'password' ? 'autocomplete="new-password"' : '' ?>
    <?= isset($errors[$name]) ? 'aria-invalid="true" aria-describedby="error-' . $escape($name) . '"' : '' ?>>
<?php if (isset($errors[$name])): ?><small id="error-<?= $escape($name) ?>"><?= $escape(_($errors[$name])) ?></small><?php endif; ?>
</div>
<?php endforeach; ?>
<?php if ($step === 'database' && $vaultAvailable): ?><label class="choice"><input type="checkbox" name="fields[use_vault]" value="1"
    <?= ($submitted ? isset($submitted['use_vault']) : $state['vault']) ? 'checked' : '' ?>><?= $escape(_('Store credentials in Vault')) ?></label><?php endif; ?>
<?php elseif ($step === 'review'): ?>
<?php if ($isUpgrade): ?>
<dl><dt><?= $escape(_('Installed version')) ?></dt><dd><?= $escape($state['versions']['current']) ?></dd>
<dt><?= $escape(_('Target version')) ?></dt><dd><?= $escape($state['versions']['target']) ?></dd></dl>
<?php if (! empty($state['versions']['pending'])): ?><p><?= $escape(_('Migration sequence')) ?> · <?= $escape(implode(' → ', $state['versions']['pending'])) ?></p><?php endif; ?>
<p><?= $escape(_('Starting the update applies database migrations, updates extensions and regenerates the application cache.')) ?></p>
<?php else: ?>
<?php foreach ($summary as $key => $rows): ?><div class="summary"><h2><?= $escape($labels[$key]) ?></h2>
<button class="link" name="action" value="edit" formaction="deployment.php?section=<?= $escape($key) ?>"><?= $escape(_('Edit')) ?> <span class="sr"><?= $escape($labels[$key]) ?></span></button>
<dl><?php foreach ($rows as $field): ?><dt><?= $escape(_($field['label'])) ?></dt><dd><?= $escape($field['value']) ?></dd><?php endforeach; ?></dl></div><?php endforeach; ?>
<p><?= $escape(_('Starting installation writes the configuration files and initializes both databases.')) ?></p>
<?php endif; ?>
<?php elseif ($step === 'execute'): ?>
<ul class="results" aria-live="polite"><?php foreach ($operations as $key => $label): ?>
<li><span><?= $escape(_($label)) ?></span><b data-complete="<?= ($state['operations'][$key] ?? '') === 'completed' ? '1' : '0' ?>" data-operation="<?= $escape($key) ?>"><?= $escape(_(ucfirst($state['operations'][$key] ?? 'pending'))) ?></b></li>
<?php endforeach; ?></ul>
<ul class="results" id="upgrade-progress" aria-live="polite" data-labels="<?= $escape(json_encode($operationLabels)) ?>" data-statuses="<?= $escape(json_encode($statusLabels)) ?>"><?php foreach ($timeline ?? [] as $name => $status): ?>
<li><span><?= $escape($displayOperation($name)) ?></span><b><?= $escape($statusLabels[$status] ?? $status) ?></b></li>
<?php endforeach; ?></ul>
<?php if ($interrupted): ?><p role="alert"><?= $escape(_('The last request ended without confirming its result. Check the server before resuming.')) ?></p><?php endif; ?>
<?php if (isset($state['reason'])): ?><p role="alert"><?= $escape(_($state['reason'])) ?></p><?php endif; ?>
<?php if ($blocked): ?><p><?= $escape(_('Verify the last operation in the server logs before resuming.')) ?></p><?php endif; ?>
<?php elseif ($step === 'extensions'): ?>
<?php if (($state['extensionAttempt'] ?? '') === 'running'): ?><p role="alert"><?= $escape(_('Check the installed extensions before selecting any remaining items.')) ?></p><?php endif; ?>
<p><?= $escape(_('Select the extensions to install. Leave the selection empty to continue.')) ?></p>
<?php foreach ($extensions as $group => $items): ?><fieldset><legend><?= $escape(_(ucfirst($group))) ?></legend>
<?php if (! $items): ?><p><?= $escape(_('No extensions available.')) ?></p><?php endif; ?>
<?php foreach ($items as $id => $item):
    $version = $item[$item['is_installed'] ? 'installed_version' : 'available_version'] ?? '';
?>
<label class="choice">
    <input type="checkbox" name="<?= $escape($group) ?>[]" value="<?= $escape($id) ?>" <?= $item['is_installed'] ? 'disabled checked' : '' ?>>
    <span><strong><?= $escape($item['rname'] ?? $item['title'] ?? $id) ?></strong><br>
        <?= $escape(_('Version') . ' ' . ($version === '' ? _('N/A') : $version)) ?>
        <?php if ($item['is_installed']): ?> · <?= $escape(_('Installed')) ?>
        <?php elseif (($state['extensions'][$group][$id]['install'] ?? null) === false): ?> · <?= $escape(_('Failed')) ?>
        <?php endif; ?>
    </span>
</label>
<?php endforeach; ?></fieldset><?php endforeach; ?>
<?php elseif ($step === 'finish' || $step === 'done'): ?>
<?php if (! empty($state['version'])): ?><p class="badge"><?= $escape(_('Version') . ' ' . $state['version']) ?></p><?php endif; ?>
<?php if (isset($state['completedAt'])):
    $completedAt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s T', $state['completedAt']);
    if ($completedAt !== false):
        $utcDate = class_exists(IntlDateFormatter::class)
            ? (new IntlDateFormatter($language, IntlDateFormatter::LONG, IntlDateFormatter::SHORT, 'UTC'))->format($completedAt)
            : false;
?>
<p><time id="completed-at" datetime="<?= $escape($completedAt->format(DATE_ATOM)) ?>"><?= $escape(($utcDate ?: $completedAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i')) . ' UTC') ?></time></p>
<?php endif; endif; ?>
<?php if ($isUpgrade && ! empty($timeline)): ?><details><summary><?= $escape(_('Update details')) ?></summary><ul class="results">
<?php foreach ($timeline as $name => $status): ?><li><span><?= $escape($displayOperation($name)) ?></span><b><?= $escape($statusLabels[$status] ?? $status) ?></b></li><?php endforeach; ?>
</ul></details><?php endif; ?>
<?php foreach ($state['extensions'] ?? [] as $group): foreach ($group as $item): ?>
<p><?= $escape($item['module'] ?? $item['widget']) ?> · <?= $escape($item['install'] ? _('Installed') : _('Failed')) ?></p>
<?php endforeach; endforeach; ?>
<?php if (! $isUpgrade): ?>
<h2><?= $escape(_('Thank you for installing Centreon')) ?></h2>
<p><?= $escape(_('We hope you will enjoy your monitoring experience')) ?></p>
<p><?= $escape(_('Centreon uses a telemetry system and a Centreon Customer Experience Improvement Program whereby anonymous information about the usage of this server may be sent to Centreon. This information will solely be used to improve the software user experience. You will be able to opt-out at any time about CEIP program through administration menu.')) ?></p>
<p><a href="https://docs.centreon.com/<?= $language === 'fr' ? 'fr/' : '' ?>docs/security/user-data-storage/what-is-centreon-ceip/" target="_blank" rel="noopener noreferrer"><?= $escape(_('Learn more about the Centreon Customer Experience Improvement Program')) ?></a></p>
<?php endif; ?>
<?php if ($step === 'finish'): ?><label class="choice"><input type="checkbox" name="statistics" value="1"><?= $escape(_('Share anonymous usage statistics with Centreon.')) ?></label><?php endif; ?>
<?php endif; ?>
<footer>
<?php if ($canGoBack): ?>
<button type="submit" form="deployment-back" name="action" value="back"><?= $escape(_('Back')) ?></button>
<?php endif; ?>
<?php if ($step === 'done'): ?><a class="primary" href="index.php"><?= $escape(_('Sign in to Centreon')) ?></a>
<?php elseif (($step === 'execute' && $blocked) || ($step === 'finish' && ! empty($state['finalization']))): ?>
<a href="deployment.php"><?= $escape(_('Refresh status')) ?></a>
<?php else:
    [$button, $caption] = match ($step) {
        'review' => ['start', $isUpgrade ? _('Start update') : _('Start installation')],
        'execute' => in_array('retryable', $state['operations'], true) ? ['retry', _('Retry operation')] : ['run', _('Run pending operations')], 'finish' => ['finish', _('Finish installation')],
        'checks' => ['next', in_array(false, $checks, true) ? _('Check again') : _('Next')],
        default => ['next', _('Next')],
    };
?>
<button class="primary" name="action" value="<?= $button ?>"><?= $escape($caption) ?></button>
<?php endif; ?>
</footer>
</form>
<?php endif; ?>
<p id="network-status" role="status"></p>
</section>
</main></body></html>
