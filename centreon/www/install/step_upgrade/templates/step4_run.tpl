{capture assign='heading'}<h1 id="run_title" data-done="{t}Your platform is upgraded{/t}" data-failed="{t}The upgrade is paused{/t}">{t}Upgrading your platform{/t}</h1>{/capture}
{capture assign='lead'}{t}A module that fails does not stop the upgrade. Keep this page open until the end.{/t}{/capture}
{capture assign='troubleshoot'}
    <div class="wz-message is-error" id="troubleshoot" role="alert" hidden>
        {include file='icon.tpl' name='warn'}
        <span>
            {t 1=$logDirectory}Look for the cause in prod.upgrade.log and prod.web.log, in "%1". Fix the problem, then select Refresh.{/t}
            {t 1=$sqlDirectory}The SQL files are in "%1": do not edit them unless you know what you are doing.{/t}
        </span>
    </div>
{/capture}
{capture assign='script'}
<script>
    wizard.labels = [
        ['upgrade', '{t escape=js}%1 to %2{/t}'],
        ['migrations', '{t escape=js}Database migrations{/t}'],
        ['engineContext', '{t escape=js}Engine context configuration{/t}'],
        ['module', '{t escape=js}Module %1{/t}'],
        ['modules', '{t escape=js}Modules upgrade{/t}'],
        ['cache', '{t escape=js}Application cache generation{/t}']
    ];
    wizard.versions = ['{$current|escape:'javascript'}'{foreach from=$pendingVersions item=version}, '{$version|escape:'javascript'}'{/foreach}];
{literal}
    (() => {
        const labels = Object.fromEntries(wizard.labels);
        const [current, ...versions] = wizard.versions;
        const RETRY_MODULE = 'Failed, retry it from the Extension Manager';
        // The engine context does not hold the modules and the cache back, but it does hold Next.
        let hasEngineContextFailed = false;

        const addUpgrade = (from, to) => wizard.addTask(
            `upgrade-${to}`,
            labels.upgrade.replace('%1', from).replace('%2', to),
            'migrations'
        );

        const fail = (key, message) => {
            wizard.setTask(key, 'failed', message);
            wizard.endTasks(false);
        };

        /** Send a request: onAnswer gets the parsed response or null, onError the HTTP status. */
        const request = (url, data, onAnswer, onError) => {
            jQuery.ajax({
                type: 'POST',
                url,
                data,
                dataType: 'text',
                success: (response) => onAnswer(wizard.parse(response)),
                error: ({ status }) => onError(status)
            });
        };

        /** The server may still be working behind a request that got no answer. */
        const isUnanswered = (status) => [0, 502, 504].includes(status);

        const upgrade = (from, to) => {
            const key = `upgrade-${to}`;
            addUpgrade(from, to);
            wizard.setTask(key, 'running');
            request('./step_upgrade/process/process_step4.php', { current: from, next: to }, (data) => {
                if (data?.result !== '0') {
                    fail(key, wizard.toText(data?.msg) || 'Unexpected response');

                    return;
                }
                wizard.setTask(key, 'done');
                data.next ? upgrade(data.current, data.next) : migrate();
            }, () => fail(key, 'Request failed'));
        };

        const migrate = () => {
            wizard.setTask('migrations', 'running');
            request('./step_upgrade/process/process_migrations.php', null, (data) => {
                if (data?.result !== 0) {
                    fail('migrations', wizard.toText(data?.msg) || 'Unexpected response');

                    return;
                }
                wizard.setTask('migrations', 'done');
                createEngineContext();
            }, (status) => fail('migrations', isUnanswered(status)
                ? 'No answer, the migrations may still be running: wait, then Refresh'
                : 'Request failed'));
        };

        const createEngineContext = () => {
            const end = (error) => {
                hasEngineContextFailed = error !== null;
                wizard.setTask('engineContext', error === null ? 'done' : 'failed', error ?? '');
                listModules();
            };
            wizard.setTask('engineContext', 'running');
            request(
                './steps/process/createEngineContextConfiguration.php',
                null,
                (data) => end(data?.result === 0 ? null : wizard.toText(data?.msg) || 'Unexpected response'),
                () => end('Request failed')
            );
        };

        const warnAboutModules = (message) => {
            wizard.addTask('modules', labels.modules, 'cache');
            wizard.setTask('modules', 'warning', message);
        };

        const listModules = () => {
            request('./step_upgrade/process/process_modules.php', { action: 'list' }, (data) => {
                if (! data || data.warning) {
                    warnAboutModules(wizard.toText(data?.msg) || RETRY_MODULE);
                }
                const modules = data?.modules ?? [];
                modules.forEach((id) => wizard.addTask(`module-${id}`, labels.module.replace('%1', id), 'cache'));
                upgradeModule(modules, 0);
            }, () => {
                warnAboutModules(RETRY_MODULE);
                clearCache();
            });
        };

        /** One request per module: a failure is a warning, but an update still running stops the wizard. */
        const upgradeModule = (modules, index) => {
            if (index === modules.length) {
                clearCache();

                return;
            }
            const key = `module-${modules[index]}`;
            const report = (state, message) => {
                wizard.setTask(key, state, message);
                upgradeModule(modules, index + 1);
            };
            wizard.setTask(key, 'running');
            request('./step_upgrade/process/process_modules.php', { action: 'update', id: modules[index] }, (data) => {
                if (data?.busy) {
                    // The next update and the cache clear would overlap the running one.
                    fail(key, wizard.toText(data.msg));

                    return;
                }
                if (! data || data.warning || data.result !== 0) {
                    report('warning', wizard.toText(data?.msg) || RETRY_MODULE);

                    return;
                }
                report('done');
            }, (status) => {
                if (isUnanswered(status)) {
                    fail(key, 'No answer, the upgrade may still be running or waiting for another update: wait, then Refresh');

                    return;
                }
                report('warning', RETRY_MODULE);
            });
        };

        const clearCache = () => {
            wizard.setTask('cache', 'running');
            request('./step_upgrade/process/process_modules.php', { action: 'clearCache' }, (data) => {
                if (data?.result !== 0) {
                    fail('cache', wizard.toText(data?.msg) || 'Unexpected response');

                    return;
                }
                wizard.setTask('cache', 'done');
                wizard.endTasks(! hasEngineContextFailed);
            }, () => fail('cache', 'Request failed'));
        };

        ['migrations', 'engineContext', 'cache'].forEach((key) => wizard.addTask(key, labels[key]));
        versions.forEach((version, index) => addUpgrade(versions[index - 1] ?? current, version));
        versions.length ? upgrade(current, versions[0]) : migrate();
    })();
{/literal}
</script>
{/capture}
{include file='run.tpl'}
