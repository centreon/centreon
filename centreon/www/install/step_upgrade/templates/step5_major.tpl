{* The end of an upgrade to a new major version: the moment to discover the other products. *}
<div class="wz-end wizard-step" data-step="5">
    <header class="wz-banner">
        <canvas class="wz-scene" data-scene="banner" data-progress="1" data-phase="4.8" aria-hidden="true"></canvas>
        <img class="wz-logo" src="../img/logo-centreon-white.svg" alt="Centreon">
        <p class="wz-banner-status">{include file='icon.tpl' name='check'}{t 1=$version}The upgrade is done. You now run Centreon %1.{/t}</p>
        <h1>{t}Now unlock{/t}<br>{t}the rest of Centreon{/t}</h1>
        <p class="wz-banner-lead">{t}Infra Monitoring tells you what fails. Two other products tell you why, and who feels it.{/t}</p>
    </header>
    <main>
        {include file='story_log.tpl'}
        {include file='story_experience.tpl'}
        <section class="wz-further">
            <div>
                <h2>{t}And go further with Infra Monitoring{/t}</h2>
                <p>{t}Signals from logs and user experience join your statuses, alerts and dashboards. No new console to watch.{/t}</p>
            </div>
            <ul>
                <li><h3>{include file='icon.tpl' name='tree'}{t}Business impact{/t}</h3>{t}Link each incident to the business service it threatens.{/t}<small>{t}With the Business edition{/t}</small></li>
                <li><h3>{include file='icon.tpl' name='chart'}{t}Automated reports{/t}</h3>{t}Prove your SLAs and plan capacity with 40 report templates.{/t}<small>{t}With the Business edition{/t}</small></li>
                <li><h3>{include file='icon.tpl' name='spark'}{t}AI anomaly detection{/t}</h3>{t}Thresholds that adapt to the real behavior of each resource.{/t}<small>{t}With the AIOps option{/t}</small></li>
            </ul>
        </section>
    </main>
    <footer class="wz-bar">
        <p>{t}Questions?{/t} <a href="https://www.centreon.com/contact/" target="_blank" rel="noopener">{t}Talk to an expert{/t}</a></p>
        {include file='finish.tpl'}
    </footer>
</div>
