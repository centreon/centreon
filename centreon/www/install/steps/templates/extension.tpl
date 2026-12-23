{* One module or widget to install, checked by default. *}
<label class="wz-check" for="{$type}_{$id|escape}">
    <input id="{$type}_{$id|escape}" type="checkbox" data-type="{$type}s" value="{$id|escape}" checked{if $extension.is_installed} disabled{/if}>
    <span><strong>{$name|escape}</strong><small>{if $extension.is_installed}{t}Installed{/t}{if $extension.installed_version} ({$extension.installed_version|escape}){/if}{else}{$extension.available_version|escape}{/if}</small></span>
</label>
