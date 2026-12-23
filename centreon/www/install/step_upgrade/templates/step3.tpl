{capture assign='heading'}{t}Know what changes{/t}{/capture}
{capture assign='lead'}{t}The release notes list the new features, the fixes and the known issues.{/t}{/capture}
{capture assign='title'}{t}Everything is ready{/t}{/capture}
{capture assign='intro'}{t 1=$current 2=$next}Your platform is about to be upgraded from version %1 to %2.{/t}{/capture}
{capture assign='body'}
    <div class="wz-versions">
        <div>{t}Current version{/t}<strong>{$current|escape}</strong></div>
        {include file='icon.tpl' name='arrow'}
        <div class="is-new">{t}New version{/t}<strong>{$next|escape}</strong></div>
    </div>
    <a class="wz-doc" href="https://docs.centreon.com/docs/releases/centreon-os/" target="_blank" rel="noopener">
        {include file='icon.tpl' name='book'}
        <span>{t}Release notes{/t}<small>{t}Opens the documentation in a new tab{/t}</small></span>
        {include file='icon.tpl' name='ext'}
    </a>
    <p class="wz-message">{include file='icon.tpl' name='warn'}{t}Users cannot open Centreon during the upgrade.{/t}</p>
{/capture}
{capture assign='nextLabel'}<span>{t 1=$next}Upgrade to %1{/t}<span id="countdown"></span></span>{/capture}
{capture assign='script'}
{literal}
<script>
    // Time to notice the release notes.
    (() => {
        const button = document.getElementById('next');
        const countdown = document.getElementById('countdown');
        const tick = (seconds) => {
            if (seconds === 0 && 'wasDisabled' in button.dataset) {
                // A request holds the buttons: it gives Next back.
                button.dataset.wasDisabled = 'false';
            } else {
                button.disabled = seconds > 0;
            }
            countdown.textContent = seconds > 0 ? ` (${seconds})` : '';
            if (seconds > 0 && button.isConnected) {
                setTimeout(() => tick(seconds - 1), 1000);
            }
        };
        tick(3);
    })();
</script>
{/literal}
{/capture}
{include file='split.tpl'}
