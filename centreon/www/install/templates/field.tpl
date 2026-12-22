{* One text field. The caller captures $label; $value is already escaped by the step. *}
<div class="wz-field{if !empty($narrow)} is-narrow{/if}">
    <input id="{$name}" name="{$name}" type="{$type|default:'text'}" value="{$value|default:''}" placeholder="{$placeholder|default:''}" autocomplete="off" aria-describedby="{$name}-error">
    <label for="{$name}">{$label}{if !empty($required)}<span class="wz-required"> *</span>{/if}</label>
    <p class="wz-field-error" id="{$name}-error"></p>
</div>
