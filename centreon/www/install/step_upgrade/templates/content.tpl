{* What every step of the upgrade shares, then the step itself. *}
{$total = 5}
{$number = $step}
{$scenePhase = 3}
{$previousUrl = "./step_upgrade/step`$step - 1`.php"}
{$refreshUrl = "./step_upgrade/step`$step`.php"}
{$nextUrl = "./step_upgrade/step`$step + 1`.php"}
{capture name='check'}{t}Check{/t}{/capture}
{capture name='review'}{t}Review{/t}{/capture}
{capture name='upgrade'}{t}Upgrade{/t}{/capture}
{capture name='ready'}{t}Ready{/t}{/capture}
{$phases = [$smarty.capture.check, $smarty.capture.review, $smarty.capture.upgrade, $smarty.capture.ready]}
{if $step <= 2}{$phase = 0}{else}{$phase = 1}{/if}
{include file="step`$step`.tpl"}
