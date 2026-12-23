{include file="step5_`$screen`.tpl"}
{literal}
<script>
    document.getElementById('finish')?.addEventListener('click', () => wizard.finish(
        './step_upgrade/process/process_step5.php',
        // An empty response is a success.
        (data) => (data ? data.msg || 'The response cannot be read. Check the logs, then open Centreon.' : null)
    ));
</script>
{/literal}
