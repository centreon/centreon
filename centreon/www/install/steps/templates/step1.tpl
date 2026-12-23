{capture assign='heading'}{t}See everything.{/t}<br>{t}Starting now.{/t}{/capture}
{capture assign='lead'}{t}This wizard sets up your database and your monitoring configuration.{/t}{/capture}
{capture assign='nextLabel'}{t}Start the installation{/t}{/capture}
{capture assign='facts'}
    <span class="wz-fact">{include file='icon.tpl' name='clock'}{t}About ten minutes{/t}</span>
    <span class="wz-fact">{include file='icon.tpl' name='db'}{t}Your database root access{/t}</span>
    <span class="wz-fact">{include file='icon.tpl' name='user'}{t}An administrator account{/t}</span>
{/capture}
{include file='welcome.tpl'}
