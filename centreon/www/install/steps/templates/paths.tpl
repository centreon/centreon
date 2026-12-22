{* The paths of a component, checked on the server by $process. *}
{capture assign='intro'}{t}These are the default paths. Keep them unless you use custom folders.{/t}{/capture}
{capture assign='body'}
    <form class="wz-form">
        {foreach from=$parameters item=parameter}
            {include file='field.tpl' name=$parameter.name label=$parameter.label value=$parameter.value required=$parameter.required}
        {/foreach}
    </form>
{/capture}
{capture assign='script'}
<script>
    wizard.onNext = () => wizard.submit('./steps/process/{$process}', wizard.checkPaths);
</script>
{/capture}
{include file='split.tpl'}
