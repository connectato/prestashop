{foreach $connectato.messages as $message}
  <div class="alert alert-{$message[0]|escape:'htmlall':'UTF-8'}">{$message[1]|escape:'htmlall':'UTF-8'}</div>
{/foreach}

{if $connectato.shop}
  <div class="panel" id="connectato-connection">
    <div class="panel-heading">
      <i class="icon-link"></i> {l s='Connection to Connectato' d='Modules.Connectato.Admin'}
    </div>

    {if $connectato.connected}
      <p>
        <span class="badge badge-success">{l s='Connected' d='Modules.Connectato.Admin'}</span>
      </p>
      <p>
        {l s='Delivery options, their prices and the pickup point map are set in Connectato, for this shop:' d='Modules.Connectato.Admin'}
        <strong>{$connectato.shop_url|escape:'htmlall':'UTF-8'}</strong>
      </p>
      <p class="text-muted">
        {l s='Store ID in Connectato:' d='Modules.Connectato.Admin'}
        <code>{$connectato.store_id|escape:'htmlall':'UTF-8'}</code>
      </p>
    {else}
      <p>
        <span class="badge badge-warning">{l s='Not connected' d='Modules.Connectato.Admin'}</span>
      </p>
      <p>
        {l s='The connection is made in Connectato: sign in, pick the organization, then back to this page.' d='Modules.Connectato.Admin'}
      </p>
      <p class="text-muted">
        {l s='On connecting, the module creates a Webservice key that only reads the orders and their delivery, and updates their status and tracking number.' d='Modules.Connectato.Admin'}
      </p>
    {/if}

    <div class="panel-footer">
      <form method="post" action="{$connectato.action|escape:'htmlall':'UTF-8'}" class="form-inline">
        <input type="hidden" name="connectato_token" value="{$connectato.token|escape:'htmlall':'UTF-8'}">
        {if $connectato.connected}
          <button type="submit" name="connectato_action" value="test" class="btn btn-default">
            {l s='Test the connection' d='Modules.Connectato.Admin'}
          </button>
          <button type="submit" name="connectato_action" value="disconnect" class="btn btn-default"
            onclick="return confirm('{l s='Disconnect this shop from Connectato? Its orders stop reaching Connectato until it is connected again.' d='Modules.Connectato.Admin' js=1}');">
            {l s='Disconnect' d='Modules.Connectato.Admin'}
          </button>
        {else}
          <button type="submit" name="connectato_action" value="connect" class="btn btn-primary">
            {l s='Connect' d='Modules.Connectato.Admin'}
          </button>
        {/if}
      </form>
    </div>
  </div>
{/if}
