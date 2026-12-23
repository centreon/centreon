<div class="wz-end wizard-step" data-step="9">
    <header class="wz-banner">
        <canvas class="wz-scene" data-scene="banner" data-progress="1" data-phase="2.7" aria-hidden="true"></canvas>
        <img class="wz-logo" src="../img/logo-centreon-white.svg" alt="Centreon">
        <h1>{t}Centreon is ready{/t}</h1>
        <p class="wz-banner-lead">{t}Before you log in, here is what you can do with it.{/t}</p>
    </header>
    <main class="wz-end-body">
        <div class="wz-end-head">
            <h2>{t}Open observability for everyone{/t}</h2>
            <p>{t}Three products. Use one, or combine them.{/t}</p>
        </div>
        <div class="wz-products">
            <article class="wz-product">
                <img src="./img/product-infra.svg" alt="">
                <h3 class="wz-product-name">{include file='icon.tpl' name='server'}<span>Centreon Infra Monitoring</span></h3>
                <p><strong>{t}See your whole infrastructure.{/t}</strong> {t}700+ connectors, from cloud to OT.{/t}</p>
                <ul>
                    <li>{include file='icon.tpl' name='check'}{t}Automatic discovery of your resources{/t}</li>
                    <li>{include file='icon.tpl' name='check'}{t}Open source at heart{/t}</li>
                </ul>
                <p class="wz-product-state">{include file='icon.tpl' name='check'}{t}Installed on this server{/t}</p>
            </article>
            <article class="wz-product" data-product="log">
                <img src="./img/product-log.svg" alt="">
                <h3 class="wz-product-name">{include file='icon.tpl' name='log'}<span>Centreon Log Management</span></h3>
                <p><strong>{t}Find the cause in a few clicks.{/t}</strong> {t}All your logs in one place, explained by AI.{/t}</p>
                <ul>
                    <li>{include file='icon.tpl' name='check'}{t}Native OpenTelemetry{/t}</li>
                    <li>{include file='icon.tpl' name='check'}{t}Anomaly detection without thresholds{/t}</li>
                </ul>
                <a class="wz-product-state" href="https://www.centreon.com/centreon-log-management/" target="_blank" rel="noopener" aria-label="{t}Discover{/t} Centreon Log Management">{t}Discover{/t}{include file='icon.tpl' name='arrow'}</a>
            </article>
            <article class="wz-product" data-product="experience">
                <img src="./img/product-experience.svg" alt="">
                <h3 class="wz-product-name">{include file='icon.tpl' name='exp'}<span>Centreon Experience Monitoring</span></h3>
                <p><strong>{t}Know before your users do.{/t}</strong> {t}Your critical journeys, tested around the clock.{/t}</p>
                <ul>
                    <li>{include file='icon.tpl' name='check'}{t}Real browsers, no code to write{/t}</li>
                    <li>{include file='icon.tpl' name='check'}{t}Core Web Vitals from real users{/t}</li>
                </ul>
                <a class="wz-product-state" href="https://www.centreon.com/centreon-experience-monitoring/" target="_blank" rel="noopener" aria-label="{t}Discover{/t} Centreon Experience Monitoring">{t}Discover{/t}{include file='icon.tpl' name='arrow'}</a>
            </article>
        </div>
        {include file='links.tpl'}
    </main>
    <footer class="wz-bar">
        <label class="wz-statistics" for="send_statistics">
            <input id="send_statistics" type="checkbox" checked>
            <span><strong>{t}Help improve Centreon with anonymous usage statistics{/t}</strong>{t}You can change your mind at any time in the Administration menu.{/t}</span>
        </label>
        <a href="https://ceip.centreon.com" target="_blank" rel="noopener">{t}About the program{/t}</a>
        <button type="button" class="wz-button is-light is-large" id="finish">{t}Log in to Centreon{/t}{include file='icon.tpl' name='arrow'}</button>
    </footer>
</div>
{literal}
<script>
    document.getElementById('finish').addEventListener('click', () => wizard.finish(
        './steps/process/process_step9.php',
        (data) => (data?.result ? null : data?.message || 'The response cannot be read. Check the logs, then open Centreon.')
    ));
</script>
{/literal}
