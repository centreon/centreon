{capture assign='heading'}{t}A new version{/t}<br>{t}is waiting.{/t}{/capture}
{capture assign='lead'}{t}This wizard upgrades your platform and keeps your configuration.{/t}{/capture}
{capture assign='note'}<p class="wz-hero-note">{include file='icon.tpl' name='warn'}{t}Back up your databases before you go any further.{/t}</p>{/capture}
{capture assign='nextLabel'}{t}Start the upgrade{/t}{/capture}
{capture assign='facts'}<span class="wz-fact">{include file='icon.tpl' name='db'}{t}A recent database backup{/t}</span>{/capture}
{include file='welcome.tpl'}
