{capture assign='heading'}{t}Add what you need, now or later{/t}{/capture}
{capture assign='lead'}{t}Everything here can also be installed from the Extension Manager.{/t}{/capture}
{capture assign='title'}{t}Modules and widgets{/t}{/capture}
{capture assign='body'}
    {if $modules}
        <h3 class="wz-subtitle">{t}Modules{/t}</h3>
        <div class="wz-items">
            {foreach from=$modules item=module key=id}{include file='extension.tpl' type='module' extension=$module name=$module.rname}{/foreach}
        </div>
    {/if}
    {if $widgets}
        <h3 class="wz-subtitle">{t}Widgets{/t}</h3>
        <div class="wz-items">
            {foreach from=$widgets item=widget key=id}{include file='extension.tpl' type='widget' extension=$widget name=$widget.title}{/foreach}
        </div>
    {/if}
    {if !$modules && !$widgets}<p>{t}There is nothing to install on this server.{/t}</p>{/if}
{/capture}
{capture assign='footer'}
    <button type="button" class="wz-button wz-push" id="next" onclick="wizard.next()"><span id="next_label" data-next="{t}Next{/t}" data-install="{t}Install the selection{/t}" data-installing="{t}Installing{/t}">{t}Next{/t}</span>{include file='icon.tpl' name='arrow'}</button>
{/capture}
{capture assign='script'}
{literal}
<script>
    (() => {
        const labels = document.getElementById('next_label').dataset;
        const button = document.getElementById('next');
        const setLabel = (label) => { document.getElementById('next_label').textContent = label; };
        const boxes = [...document.querySelectorAll('.wz-items input')];
        const selected = () => boxes.filter((box) => box.checked && ! box.disabled);
        const showState = () => setLabel(selected().length ? labels.install : labels.next);
        const setNote = (box, note, isFailed) => {
            box.closest('label').classList.toggle('is-failed', isFailed);
            box.closest('label').querySelector('small').textContent = note;
        };

        // Part of the selection may be installed: only the server knows, and a retry would install it twice.
        const showInstalled = (message) => {
            const showList = () => wizard.refresh(message);
            button.disabled = false;
            // Until the list is loaded.
            wizard.onNext = showList;
            showList();
        };

        const install = () => {
            const selection = selected();
            const pick = (type) => selection.filter((box) => box.dataset.type === type).map((box) => box.value);
            const modules = pick('modules');
            const widgets = pick('widgets');
            button.disabled = true;
            boxes.forEach((box) => { box.dataset.wasDisabled = box.disabled; box.disabled = true; });
            setLabel(labels.installing);
            wizard.alert('');

            wizard.request('./steps/process/process_step8.php', { modules, widgets }, (result) => {
                if (! result) {
                    showInstalled('The result cannot be read. Check the logs: this list shows what is installed now.');

                    return;
                }
                // A module may come as the dependency of another one: every box is checked against the result.
                boxes.forEach((box) => {
                    if (box.dataset.wasDisabled === 'true') {
                        return;
                    }
                    const isInstalled = result[box.dataset.type]?.[box.value]?.install === true;
                    const isTried = selection.includes(box);
                    box.checked = isInstalled;
                    box.disabled = isInstalled;
                    if (isInstalled || isTried) {
                        setNote(box, isInstalled ? 'Installed' : 'Not installed. Select it again to retry, or do it later.', ! isInstalled);
                    }
                });
                button.disabled = false;
                showState();
            }, (message, status) => {
                if (wizard.isUnanswered(status)) {
                    // Nothing can be sent again while the server may still be working.
                    wizard.alert('No answer, the installation may still be running: wait, then reload the page.');

                    return;
                }
                showInstalled('An extension failed: check the logs. Clear the selection to go on without the others.');
            });
        };

        boxes.forEach((box) => box.addEventListener('change', showState));
        showState();
        wizard.onNext = () => (selected().length ? install() : wizard.load('./steps/step.php?action=nextStep&from=8'));
    })();
</script>
{/literal}
{/capture}
{include file='split.tpl'}
