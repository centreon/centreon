{capture assign='heading'}<h1 id="run_title" data-done="{t}Your platform is built{/t}" data-failed="{t}The installation is paused{/t}">{t}Building your platform{/t}</h1>{/capture}
{capture assign='lead'}{t}The database and the cache are being created. Keep this page open until the end.{/t}{/capture}
{capture assign='troubleshoot'}<p class="wz-message is-error" id="troubleshoot" role="alert" hidden>{include file='icon.tpl' name='warn'}{t}One task failed. Fix the problem, then select Refresh, or go back to change the database settings.{/t}</p>{/capture}
{capture assign='previousButton'}<button type="button" class="wz-button is-ghost" id="previous" onclick="wizard.previous()" hidden>{t}Back{/t}</button>{/capture}
{capture assign='script'}
<script>
    // Run in this order, each one after the success of the previous one.
    wizard.tasks = [
        ['configFileSetup', '{t escape=js}Setting up configuration file{/t}'],
        ['installConfigurationDb', '{t escape=js}Configuration database{/t}'],
        ['installStorageDb', '{t escape=js}Storage database{/t}'],
        ['createDbUser', '{t escape=js}Creating database user{/t}'],
        ['insertBaseConf', '{t escape=js}Setting up basic configuration{/t}'],
        ['partitionTables', '{t escape=js}Partitioning database tables{/t}'],
        ['migrateDatabases', '{t escape=js}Applying database migrations{/t}'],
        ['generationCache', '{t escape=js}Generating application cache{/t}']
    ];
{literal}
    (() => {
        const { tasks } = wizard;

        const run = (index) => {
            if (index === tasks.length) {
                wizard.endTasks(true);

                return;
            }
            const [key] = tasks[index];
            wizard.setTask(key, 'running');
            wizard.request(`./steps/process/${key}.php`, null, (data) => {
                if (data?.result != 0) {
                    wizard.failTask(key, wizard.toText(data?.msg) || 'Unexpected response');

                    return;
                }
                wizard.setTask(key, 'done');
                run(index + 1);
            }, (message) => wizard.failTask(key, message));
        };

        tasks.forEach(([key, label]) => wizard.addTask(key, label));
        run(0);
    })();
{/literal}
</script>
{/capture}
{include file='run.tpl'}
