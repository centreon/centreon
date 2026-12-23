{* A step to read or to fill in: its purpose on the left, its content on the right. *}
<div class="wz-split wizard-step" data-step="{$step}" data-previous="{$previousUrl}" data-refresh="{$refreshUrl}" data-next="{$nextUrl}">
    <section class="wz-side">
        <canvas class="wz-scene" data-scene="side" data-progress="{$number / $total}" data-phase="{$number * 0.35 + $scenePhase}" aria-hidden="true"></canvas>
        <img class="wz-logo" src="../img/logo-centreon-white.svg" alt="Centreon">
        <h1>{$heading|default:''}</h1>
        <p class="wz-side-lead">{$lead|default:''}</p>
        <div class="wz-count">
            <div class="wz-segments" aria-hidden="true">
                {for $index = 1 to $total}<span{if $index < $number} class="is-done"{elseif $index == $number} class="is-current"{/if}></span>{/for}
            </div>
            <span>{t 1=$number 2=$total}Step %1 of %2{/t}</span>
        </div>
    </section>
    <main class="wz-main">
        <ol class="wz-phases">
            {foreach from=$phases item=label key=index}
                <li{if $index < $phase} class="is-done"{elseif $index == $phase} class="is-current" aria-current="step"{/if}>
                    <span class="wz-phase-mark">{if $index < $phase}{include file='icon.tpl' name='check'}{else}{$index + 1}{/if}</span>{$label}
                </li>
            {/foreach}
        </ol>
        <div class="wz-body">
            <div>
                <h2 class="wz-title">{$title|default:''}</h2>
                <p class="wz-intro">{$intro|default:''}</p>
            </div>
            {$body|default:''}
        </div>
        <div class="wz-foot">
            {if !empty($footer)}
                {$footer}
            {else}
                <button type="button" class="wz-button is-text" id="previous" onclick="wizard.previous()">{t}Back{/t}</button>
                <button type="button" class="wz-button wz-push" id="next" onclick="wizard.next()">{if !empty($nextLabel)}{$nextLabel}{else}{t}Next{/t}{/if}{include file='icon.tpl' name='arrow'}</button>
            {/if}
        </div>
    </main>
</div>
{$script|default:''}
