{capture assign='product'}experience{/capture}
{capture assign='productName'}{include file='icon.tpl' name='exp'}Centreon Experience Monitoring{/capture}
{capture assign='question'}{t}Everything is green.{/t}<br>{t}So why do users complain?{/t}{/capture}
{capture assign='answer'}{t}Extend your monitoring to what users really experience, on your public sites and your internal applications.{/t}{/capture}
{capture assign='features'}
    <li>{include file='icon.tpl' name='check'}<span><strong>{t}Know before your users{/t}</strong>{t}Real browsers replay your critical journeys around the clock.{/t}</span></li>
    <li>{include file='icon.tpl' name='check'}<span><strong>{t}Alerts with evidence{/t}</strong>{t}Screenshot, network trace and component at fault.{/t}</span></li>
    <li>{include file='icon.tpl' name='check'}<span><strong>{t}Real user experience{/t}</strong>{t}Core Web Vitals from real visits, with no personal data.{/t}</span></li>
    <li>{include file='icon.tpl' name='check'}<span><strong>{t}Ready for peak days{/t}</strong>{t}Load tests based on your real traffic, with the Business edition.{/t}</span></li>
{/capture}
{capture assign='art'}{include file='art_experience.tpl'}{/capture}
{capture assign='facts'}{t}No-code scenarios. Core Web Vitals. Eco-design score for every page.{/t}{/capture}
{capture assign='actionButton'}<a class="wz-button" href="https://www.centreon.com/centreon-experience-monitoring/" target="_blank" rel="noopener">{t}Discover Experience Monitoring{/t}{include file='icon.tpl' name='arrow'}</a>{/capture}
{include file='story.tpl'}
