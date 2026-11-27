<section id="connectato-delivery" class="connectato-delivery{if $connectato_delivery.place == 'detail'} box{/if}">
  <h3 class="h3">{l s='Delivery' d='Modules.Connectato.Display'}</h3>
  <p>{$connectato_delivery.option_name|escape:'htmlall':'UTF-8'}</p>
  {if $connectato_delivery.point}
    <p>
      <strong>{l s='Pickup point' d='Modules.Connectato.Display'}</strong><br>
      {$connectato_delivery.point.name|escape:'htmlall':'UTF-8'}<br>
      {$connectato_delivery.point.place|escape:'htmlall':'UTF-8'}
    </p>
  {/if}
</section>
