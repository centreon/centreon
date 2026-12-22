{* The end of an upgrade within the same major version: straight to the point. *}
<main class="wz-full wizard-step" data-step="5">
    <canvas class="wz-scene" data-scene="full" data-progress="1" data-phase="4.8" aria-hidden="true"></canvas>
    <img class="wz-logo" src="../img/logo-centreon-white.svg" alt="Centreon">
    <h1 class="wz-hero-title">{t}You are up to date{/t}</h1>
    <p class="wz-hero-lead">{t 1=$version}Your platform now runs Centreon %1.{/t}</p>
    {include file='links.tpl'}
    <div class="wz-hero-foot">
        {include file='finish.tpl'}
    </div>
</main>
