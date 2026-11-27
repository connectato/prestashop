{**
 * The map's box under a pickup option, inside the delivery step's form:
 * Connectato's widget (its hidden input carries the point's ref with the
 * form) and the module's own message line. views/js/pickup.js saves each
 * point the buyer picks.
 *}
{if $connectato_pickup.box}
  <div class="connectato-pickup"
    data-connectato-pickup
    data-option="{$connectato_pickup.box.option|escape:'html':'UTF-8'}"
    data-save-url="{$connectato_pickup.box.save_url|escape:'html':'UTF-8'}"
    data-token="{$connectato_pickup.box.token|escape:'html':'UTF-8'}"
    data-not-saved="{$connectato_pickup.not_saved|escape:'html':'UTF-8'}"
    data-no-point="{$connectato_pickup.no_point|escape:'html':'UTF-8'}">
    <pickup-point-map
      key="{$connectato_pickup.box.key|escape:'html':'UTF-8'}"
      option="{$connectato_pickup.box.option|escape:'html':'UTF-8'}"
      name="{$connectato_pickup.box.field|escape:'html':'UTF-8'}"
      {if $connectato_pickup.box.point}point="{$connectato_pickup.box.point|escape:'html':'UTF-8'}"{/if}
      {if $connectato_pickup.box.near}near="{$connectato_pickup.box.near|escape:'html':'UTF-8'}"{/if}
      {if $connectato_pickup.box.price}price="{$connectato_pickup.box.price|escape:'html':'UTF-8'}"{/if}
      {if $connectato_pickup.box.locale}locale="{$connectato_pickup.box.locale|escape:'html':'UTF-8'}"{/if}
    ></pickup-point-map>
    <p class="connectato-pickup__unavailable" role="alert">{$connectato_pickup.unavailable|escape:'html':'UTF-8'}</p>
    <p class="connectato-pickup__message" role="alert" hidden></p>
  </div>
{else}
  <div class="connectato-pickup">
    <p class="connectato-pickup__message" role="alert">{$connectato_pickup.unavailable|escape:'html':'UTF-8'}</p>
  </div>
{/if}
