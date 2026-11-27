<div class="panel" id="connectato-status">
  <div class="panel-heading">
    <i class="icon-stethoscope"></i> {l s='Status' d='Modules.Connectato.Status'}
  </div>

  <ul class="list-unstyled">
    {foreach $connectato.lines as $line}
      <li class="connectato-status-{$line.state|escape:'htmlall':'UTF-8'}">
        {if $line.state == 'ok'}
          <i class="icon-check text-success"></i>
        {elseif $line.state == 'warning'}
          <i class="icon-warning text-warning"></i>
        {elseif $line.state == 'failed'}
          <i class="icon-times text-danger"></i>
        {else}
          <i class="icon-question-circle text-muted"></i>
        {/if}
        {$line.text|escape:'htmlall':'UTF-8'}
      </li>
    {/foreach}
  </ul>
</div>
