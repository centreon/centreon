<svg role="img" aria-label="{t}Illustration: a user journey that fails at the payment step, with the component at fault pointed out{/t}" viewBox="0 0 520 380">
    <path d="M76 62h368" stroke="#a7ead9" stroke-width="3"/>
    {capture name='home'}{t}Home{/t}{/capture}
    {capture name='login'}{t}Log in{/t}{/capture}
    {capture name='search'}{t}Search{/t}{/capture}
    {foreach from=[$smarty.capture.home, $smarty.capture.login, $smarty.capture.search] key=index item=label}
        <circle cx="{76 + $index * 123}" cy="62" r="20" fill="#0e8f7c"/>
        <path d="M{69 + $index * 123} 62.5l5 5 9.5-10" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
        <text x="{76 + $index * 123}" y="106" text-anchor="middle" font-weight="500" fill="#00003d">{$label}</text>
    {/foreach}
    <circle cx="445" cy="62" r="20" fill="#b23333"/>
    <path d="M439 56l12 12M451 56l-12 12" stroke="#fff" stroke-width="3" stroke-linecap="round"/>
    <text x="445" y="106" text-anchor="middle" font-weight="500" fill="#00003d">{t}Pay{/t}</text>
    {foreach from=[[24, 120, '#37d6ae'], [110, 90, '#37d6ae'], [160, 150, '#0e8f7c'], [230, 70, '#37d6ae'], [270, 210, '#ff6e6e']] key=index item=bar}
        <rect x="24" y="{138 + $index * 28}" width="472" height="16" rx="4" fill="#eef8f6"/>
        <rect x="{$bar[0]}" y="{138 + $index * 28}" width="{$bar[1]}" height="16" rx="4" fill="{$bar[2]}"/>
    {/foreach}
    <rect x="24" y="304" width="472" height="56" rx="8" fill="#06463d"/>
    <circle cx="52" cy="332" r="12" fill="#5fe3c2"/>
    <path d="M52 326v7M52 337.5v.1" stroke="#06463d" stroke-width="3" stroke-linecap="round"/>
    <text x="78" y="328" font-weight="700" fill="#fff">{t}Component at fault: third-party script{/t}</text>
    <rect x="78" y="338" width="220" height="8" rx="4" fill="#3f8177"/>
</svg>
