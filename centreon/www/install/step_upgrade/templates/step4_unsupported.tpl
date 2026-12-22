{* The current version is older than the first upgrade script still shipped. *}
<main class="wz-full wizard-step" data-step="4">
    <canvas class="wz-scene" data-scene="full" data-progress="0.4" data-phase="5" aria-hidden="true"></canvas>
    <img class="wz-logo" src="../img/logo-centreon-white.svg" alt="Centreon">
    <h1 class="wz-hero-title">{t}Your version is too old for this upgrade{/t}</h1>
    <p class="wz-hero-lead">{t 1=$current 2=$minimumVersion}Your platform runs version %1. This release needs Centreon %2 or later.{/t}</p>
    <p class="wz-hero-note is-error" role="alert">{include file='icon.tpl' name='warn'}{t}Upgrade to an intermediate release (2.8.x) first.{/t}</p>
</main>
