{* What every step of the installation shares, then the step itself. *}
{$total = 9}
{if $step == '6.1'}{$number = 6}{else}{$number = $step}{/if}
{$scenePhase = 0}
{$refreshUrl = './steps/step.php?action=stepContent'}
{if $step == '6.1'}{$from = '6Vault'}{else}{$from = $step}{/if}
{$previousUrl = "./steps/step.php?action=previousStep&amp;from=`$from`"}
{$nextUrl = "./steps/step.php?action=nextStep&amp;from=`$from`"}
{capture name='check'}{t}Check{/t}{/capture}
{capture name='configure'}{t}Configure{/t}{/capture}
{capture name='install'}{t}Install{/t}{/capture}
{capture name='ready'}{t}Ready{/t}{/capture}
{$phases = [$smarty.capture.check, $smarty.capture.configure, $smarty.capture.install, $smarty.capture.ready]}
{if $step <= 2}{$phase = 0}{elseif $step < 7}{$phase = 1}{else}{$phase = 2}{/if}
{include file="step`$step`.tpl"}
