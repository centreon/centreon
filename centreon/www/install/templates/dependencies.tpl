{* The PHP modules required by Centreon, the missing ones first. *}
{capture assign='title'}{if $libs.unloaded}{t}Your server needs a change{/t}{else}{t}Your server is ready{/t}{/if}{/capture}
{capture assign='intro'}{if $libs.unloaded}{t}Fix the items marked in red, restart PHP, then check again.{/t}{else}{t}All modules are loaded. There is nothing to fix.{/t}{/if}{/capture}
{capture assign='body'}
    <ul class="wz-list">
        {foreach from=$libs.unloaded key=name item=value}
            <li class="is-missing"><span class="wz-mark">{include file='icon.tpl' name='x'}</span>{$name}<code>{$value}</code><span class="wz-hidden">{t}Not loaded{/t}</span></li>
        {/foreach}
        {foreach from=$libs.loaded key=name item=value}
            <li><span class="wz-mark">{include file='icon.tpl' name='check'}</span>{$name}<code>{$value}</code><span class="wz-hidden">{t}Loaded{/t}</span></li>
        {/foreach}
    </ul>
{/capture}
{if $libs.unloaded}
{capture assign='footer'}
    <button type="button" class="wz-button is-text" id="previous" onclick="wizard.previous()">{t}Back{/t}</button>
    <button type="button" class="wz-button wz-push" id="refresh" onclick="wizard.refresh()">{include file='icon.tpl' name='refresh'}{t}Check again{/t}</button>
{/capture}
{/if}
{include file='split.tpl'}
