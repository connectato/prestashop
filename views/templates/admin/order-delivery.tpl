<div class="card mt-2" id="connectato-delivery" data-connectato-delivery
  {if $connectato_delivery.change && !$connectato_delivery.change.unavailable}
    data-order="{$connectato_delivery.order_id|intval}"
    data-point="{$connectato_delivery.change.point|escape:'htmlall':'UTF-8'}"
    data-url="{$connectato_delivery.change.url|escape:'htmlall':'UTF-8'}"
    data-token="{$connectato_delivery.change.token|escape:'htmlall':'UTF-8'}"
    data-failed="{$connectato_delivery.change.failed|escape:'htmlall':'UTF-8'}"
  {/if}>
  <div class="card-header">
    <h3 class="card-header-title">
      <i class="material-icons">local_shipping</i> {l s='Delivery through Connectato' d='Modules.Connectato.Display'}
    </h3>
  </div>

  <div class="card-body">
    <div data-connectato-message>
      {if $connectato_delivery.message}
        <div class="alert alert-{$connectato_delivery.message.type|escape:'htmlall':'UTF-8'}" role="alert">
          <p class="alert-text">{$connectato_delivery.message.text|escape:'htmlall':'UTF-8'}</p>
        </div>
      {/if}
    </div>

    <div class="row">
      <div class="col-md-6">
        <p class="mb-1"><strong>{l s='Delivery option' d='Modules.Connectato.Display'}</strong></p>
        <p>
          {$connectato_delivery.option_name|escape:'htmlall':'UTF-8'}
          {if $connectato_delivery.couriers}
            <br><span class="text-muted">{l s='Couriers:' d='Modules.Connectato.Display'} {$connectato_delivery.couriers|escape:'htmlall':'UTF-8'}</span>
          {/if}
        </p>
      </div>

      {if $connectato_delivery.pickup_point}
        <div class="col-md-6">
          <p class="mb-1"><strong>{l s='Pickup point' d='Modules.Connectato.Display'}</strong></p>
          {if $connectato_delivery.point}
            <p>
              {$connectato_delivery.point.name|escape:'htmlall':'UTF-8'}<br>
              {$connectato_delivery.point.place|escape:'htmlall':'UTF-8'}<br>
              <span class="text-muted">{$connectato_delivery.point_carrier|escape:'htmlall':'UTF-8'}, {$connectato_delivery.point.carrier_point_id|escape:'htmlall':'UTF-8'}</span>
            </p>
          {else}
            <p class="text-muted">{l s='No pickup point is chosen.' d='Modules.Connectato.Display'}</p>
          {/if}
        </div>
      {/if}
    </div>

    {if $connectato_delivery.change}
      {if $connectato_delivery.change.unavailable}
        <p class="text-muted mb-0">{$connectato_delivery.change.unavailable|escape:'htmlall':'UTF-8'}</p>
      {else}
        <p class="mb-1"><strong>{if $connectato_delivery.point}{l s='Change the pickup point' d='Modules.Connectato.Display'}{else}{l s='Choose the pickup point' d='Modules.Connectato.Display'}{/if}</strong></p>
        <pickup-point-map
          key="{$connectato_delivery.change.key|escape:'htmlall':'UTF-8'}"
          option="{$connectato_delivery.change.option|escape:'htmlall':'UTF-8'}"
          point="{$connectato_delivery.change.point|escape:'htmlall':'UTF-8'}"
          near="{$connectato_delivery.change.near|escape:'htmlall':'UTF-8'}"
          locale="{$connectato_delivery.change.locale|escape:'htmlall':'UTF-8'}"
          name="connectato_point"></pickup-point-map>
        <script src="{$connectato_delivery.change.script|escape:'htmlall':'UTF-8'}" defer></script>
        <script src="{$connectato_delivery.change.js|escape:'htmlall':'UTF-8'}" defer></script>
      {/if}
    {/if}
  </div>
</div>
