{* First screen. $errorMessages holds the wizard back until they are fixed. *}
<main class="wz-full wizard-step" data-step="1" data-refresh="{$refreshUrl}" data-next="{$nextUrl}">
    <canvas class="wz-scene" data-scene="full" data-progress="0.1" data-phase="{$scenePhase + 0.4}" aria-hidden="true"></canvas>
    <img class="wz-logo" src="../img/logo-centreon-white.svg" alt="Centreon">
    <h1 class="wz-hero-title">{$heading|default:''}</h1>
    <p class="wz-hero-lead">{$lead|default:''}</p>
    {foreach from=$errorMessages item=message}
        <p class="wz-hero-note is-error" role="alert">{include file='icon.tpl' name='warn'}{$message|escape}</p>
    {foreachelse}
        {$note|default:''}
    {/foreach}
    <div class="wz-hero-foot">
        {if $errorMessages}
            <button type="button" class="wz-button is-light is-large" id="refresh" onclick="wizard.refresh()">{include file='icon.tpl' name='refresh'}{t}Check again{/t}</button>
        {else}
            <button type="button" class="wz-button is-light is-large" id="next" onclick="wizard.next()">{$nextLabel|default:''}{include file='icon.tpl' name='arrow'}</button>
        {/if}
        <span class="wz-fact">{include file='icon.tpl' name='clock'}{t}About ten minutes{/t}</span>
        {$facts|default:''}
    </div>
</main>
