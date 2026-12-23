{* Tasks run one after the other by the script of the step, through wizard.addTask(), setTask() and endTasks(). *}
<main class="wz-full wizard-step" data-step="{$step}" data-previous="{$previousUrl}" data-refresh="{$refreshUrl}" data-next="{$nextUrl}">
    <canvas class="wz-scene" data-scene="full" data-progress="0" data-phase="{$scenePhase + 2}" aria-hidden="true"></canvas>
    <img class="wz-logo" src="../img/logo-centreon-white.svg" alt="Centreon">
    <div class="wz-run">
        <div class="wz-run-text">
            <p class="wz-run-count" aria-live="polite"><span id="tasks_done">0</span> <small id="tasks_total"></small></p>
            {$heading|default:''}
            <p class="wz-run-lead" id="run_lead">{$lead|default:''}</p>
            {$troubleshoot|default:''}
        </div>
        <ol class="wz-tasks" id="step_contents"></ol>
    </div>
    <div class="wz-hero-foot">
        <span>{t 1=$step 2=$total}Step %1 of %2{/t}</span>
        <span class="wz-push"></span>
        {$previousButton|default:''}
        <button type="button" class="wz-button is-light" id="refresh" onclick="wizard.refresh()" hidden>{include file='icon.tpl' name='refresh'}{t}Refresh{/t}</button>
        <button type="button" class="wz-button is-light" id="next" onclick="wizard.next()" disabled>{t}Next{/t}{include file='icon.tpl' name='arrow'}</button>
    </div>
</main>
{$script|default:''}
