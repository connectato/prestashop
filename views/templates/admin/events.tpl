<div class="panel" id="connectato-events">
  <div class="panel-heading">
    <i class="icon-exchange"></i> {l s='Order events to Connectato' d='Modules.Connectato.Events'}
  </div>

  {if !$connectato.connected}
    <p class="text-muted">{l s='The shop is not connected: no order events are sent.' d='Modules.Connectato.Events'}</p>
  {/if}

  <h4>{l s='Last event sent' d='Modules.Connectato.Events'}</h4>
  {if $connectato.last}
    <dl class="dl-horizontal">
      <dt>{l s='Event' d='Modules.Connectato.Events'}</dt>
      <dd>{$connectato.last.type|escape:'htmlall':'UTF-8'}</dd>
      <dt>{l s='Order' d='Modules.Connectato.Events'}</dt>
      <dd>{$connectato.last.order_id|intval}</dd>
      <dt>{l s='Sent' d='Modules.Connectato.Events'}</dt>
      <dd>{$connectato.last.attempted_at|escape:'htmlall':'UTF-8'}</dd>
      <dt>{l s='Answer' d='Modules.Connectato.Events'}</dt>
      <dd><code>{$connectato.last.answer|escape:'htmlall':'UTF-8'}</code></dd>
    </dl>
  {else}
    <p class="text-muted">{l s='No event was sent yet.' d='Modules.Connectato.Events'}</p>
  {/if}

  <h4>{l s='Not sent' d='Modules.Connectato.Events'}</h4>
  <dl class="dl-horizontal">
    <dt>{l s='Waiting to be sent' d='Modules.Connectato.Events'}</dt>
    <dd>{$connectato.counts.waiting|intval}</dd>
    <dt>{l s='Failed, to be sent again' d='Modules.Connectato.Events'}</dt>
    <dd>{$connectato.counts.failing|intval}</dd>
    <dt>{l s='Sending given up' d='Modules.Connectato.Events'}</dt>
    <dd>{$connectato.counts.failed|intval}</dd>
  </dl>

  {if $connectato.unsent}
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>{l s='Order' d='Modules.Connectato.Events'}</th>
            <th>{l s='Event' d='Modules.Connectato.Events'}</th>
            <th>{l s='Date' d='Modules.Connectato.Events'}</th>
            <th>{l s='Attempts' d='Modules.Connectato.Events'}</th>
            <th>{l s='Next attempt' d='Modules.Connectato.Events'}</th>
            <th>{l s='Last answer' d='Modules.Connectato.Events'}</th>
          </tr>
        </thead>
        <tbody>
          {foreach $connectato.unsent as $event}
            <tr>
              <td>{$event.order_id|intval}</td>
              <td>{$event.type|escape:'htmlall':'UTF-8'}</td>
              <td>{$event.occurred_at|escape:'htmlall':'UTF-8'}</td>
              <td>{$event.attempts|intval}</td>
              <td>
                {if $event.given_up}
                  {l s='Sending given up' d='Modules.Connectato.Events'}
                {else}
                  {$event.next_attempt|escape:'htmlall':'UTF-8'}
                {/if}
              </td>
              <td>
                {if $event.answer}
                  <code>{$event.answer|escape:'htmlall':'UTF-8'}</code>
                {else}
                  <span class="text-muted">{l s='Not sent yet' d='Modules.Connectato.Events'}</span>
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    </div>
  {/if}
</div>
