{include file="step5_`$screen`.tpl"}
{literal}
<script>
    document.getElementById('finish')?.addEventListener('click', () => wizard.finish(
        './step_upgrade/process/process_step5.php',
        // An empty response is a success.
        (data) => (String(data?.result) === '1' ? data.msg || 'Unexpected response' : null)
    ));
</script>
{/literal}
