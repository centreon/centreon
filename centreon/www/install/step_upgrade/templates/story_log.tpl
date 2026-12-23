{capture assign='product'}log{/capture}
{capture assign='productName'}{include file='icon.tpl' name='log'}Centreon Log Management{/capture}
{capture assign='question'}{t}An alert fires. What caused it?{/t}{/capture}
{capture assign='answer'}{t}Bring all your logs together, next to your monitoring alerts, and get to the root cause in a few clicks.{/t}{/capture}
{capture assign='features'}
    <li>{include file='icon.tpl' name='check'}<span><strong>{t}The cause, explained{/t}</strong>{t}AI sums up your logs and points to the root cause.{/t}</span></li>
    <li>{include file='icon.tpl' name='check'}<span><strong>{t}Anomalies, without thresholds{/t}</strong>{t}AI flags what drifts before it gets worse.{/t}</span></li>
    <li>{include file='icon.tpl' name='check'}<span><strong>{t}Search in plain language{/t}</strong>{t}Answers in under a second, even on massive volumes.{/t}</span></li>
    <li>{include file='icon.tpl' name='check'}<span><strong>{t}Ready for audits{/t}</strong>{t}Logs cannot be altered, and you control the retention.{/t}</span></li>
{/capture}
{capture assign='art'}{include file='art_log.tpl'}{/capture}
{capture assign='facts'}{t}Built on OpenTelemetry. Hosted in France. Billed on stored volume.{/t}{/capture}
{capture assign='actionButton'}<a class="wz-button" href="https://www.centreon.com/centreon-log-management/" target="_blank" rel="noopener">{t}Discover Log Management{/t}{include file='icon.tpl' name='arrow'}</a>{/capture}
{include file='story.tpl'}
