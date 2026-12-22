{* One product of the major upgrade screen: a question, the answer, then the features behind it. *}
<section class="wz-story" data-product="{$product|default:''}">
    <div class="wz-story-text">
        <p class="wz-story-name">{$productName|default:''}</p>
        <h2>{$question|default:''}</h2>
        <p>{$answer|default:''}</p>
        <ul>{$features|default:''}</ul>
    </div>
    <div class="wz-story-art">
        {$art|default:''}
        <p>{$facts|default:''}</p>
        {$actionButton|default:''}
    </div>
</section>
