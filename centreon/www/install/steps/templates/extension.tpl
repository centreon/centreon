{* One module or widget to install, checked by default. *}
<label class="wz-check" for="{$type}_{$id}">
    <input id="{$type}_{$id}" type="checkbox" data-type="{$type}s" value="{$id}" checked{if $extension.is_installed} disabled{/if}>
    <span><strong>{$name}</strong><small>{if $extension.is_installed}{t}Installed{/t}{if $extension.installed_version} ({$extension.installed_version}){/if}{else}{$extension.available_version}{/if}</small></span>
</label>
