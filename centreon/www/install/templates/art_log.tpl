<svg role="img" aria-label="{t}Illustration: a peak of logs, with the likely cause pointed out{/t}" viewBox="0 0 520 380">
    {foreach from=[22, 30, 26, 34, 28, 38, 32, 44, 40, 96, 118, 84, 46, 36, 40, 30, 34, 28, 32, 26] key=index item=height}
        <rect x="{24 + $index * 24}" y="{146 - $height}" width="16" height="{$height}" rx="3" fill="{if $height > 80}#b55cf7{else}#e2b8fb{/if}"/>
    {/foreach}
    <rect x="12" y="197" width="496" height="30" rx="4" fill="#fbf0ff"/>
    {foreach from=[['#c9bdd6', 60, 300], ['#ff4a4a', 90, 340], ['#c9bdd6', 70, 250], ['#fd9b27', 50, 310]] key=index item=row}
        <rect x="24" y="{176 + $index * 30}" width="6" height="12" rx="3" fill="{$row[0]}"/>
        <rect x="42" y="{176 + $index * 30}" width="{$row[1]}" height="12" rx="3" fill="#e5dcee"/>
        <rect x="146" y="{176 + $index * 30}" width="{$row[2]}" height="12" rx="3" fill="#efe8f4"/>
    {/foreach}
    <rect x="24" y="304" width="472" height="56" rx="8" fill="#470f6b"/>
    <circle cx="52" cy="332" r="12" fill="#d79bf7"/>
    <path d="M46.5 332.5l4 4 7.5-8" fill="none" stroke="#470f6b" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
    <text x="78" y="328" font-weight="700" fill="#fff">{t}Likely cause found{/t}</text>
    <rect x="78" y="338" width="250" height="8" rx="4" fill="#8a5aa8"/>
</svg>
