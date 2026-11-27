<div class="panel" id="connectato-update">
  <div class="panel-heading">
    <i class="icon-refresh"></i> {l s='Module version' d='Modules.Connectato.Update'}
  </div>

  <p>
    {l s='Installed version:' d='Modules.Connectato.Update'}
    <strong>{$connectato.installed|escape:'htmlall':'UTF-8'}</strong>
  </p>

  {if $connectato.pending}
    <div id="connectato-update-finish"
      data-url="{$connectato.upgrade_url|escape:'htmlall':'UTF-8'}"
      data-upgraded="{$connectato.upgraded_url|escape:'htmlall':'UTF-8'}"
      data-module="{$connectato.module|escape:'htmlall':'UTF-8'}"
      data-failed="{l s='PrestaShop could not finish the update.' d='Modules.Connectato.Update'}"
      data-now="{if $connectato.finish_now}1{else}0{/if}">
      <p>{l s='The files of this version are in place; PrestaShop has not finished its upgrade of the module.' d='Modules.Connectato.Update'}</p>
      <div class="alert alert-danger" data-connectato-error hidden></div>
      {if $connectato.allowed}
        <div class="panel-footer">
          <button type="button" class="btn btn-primary" data-connectato-finish>
            {l s='Finish the update' d='Modules.Connectato.Update'}
          </button>
        </div>
      {else}
        <p class="text-muted">{l s='The profile of this employee may not update modules.' d='Modules.Connectato.Update'}</p>
      {/if}
    </div>
    {if $connectato.allowed}
      {literal}
      <script>
        (function () {
          var box = document.getElementById('connectato-update-finish');
          var button = box.querySelector('[data-connectato-finish]');
          var error = box.querySelector('[data-connectato-error]');

          function fail(text) {
            error.textContent = text;
            error.hidden = false;
            button.disabled = false;
          }

          function finish() {
            var request = new XMLHttpRequest();
            button.disabled = true;
            error.hidden = true;
            request.open('POST', box.getAttribute('data-url'));
            request.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            request.onload = function () {
              var answer = null;
              try {
                answer = JSON.parse(request.responseText);
              } catch (e) {
                answer = null;
              }
              var result = answer && answer[box.getAttribute('data-module')];
              if (request.status === 200 && result && result.status === true) {
                window.location.href = box.getAttribute('data-upgraded');
                return;
              }
              fail(result && typeof result.msg === 'string' && result.msg !== '' ? result.msg : box.getAttribute('data-failed'));
            };
            request.onerror = function () {
              fail(box.getAttribute('data-failed'));
            };
            request.send();
          }

          button.addEventListener('click', finish);
          if (box.getAttribute('data-now') === '1') {
            finish();
          }
        })();
      </script>
      {/literal}
    {/if}
  {elseif !$connectato.checked}
    <p class="text-muted">{l s='The latest version could not be checked.' d='Modules.Connectato.Update'}</p>
  {elseif !$connectato.available}
    <p class="text-muted">{l s='This is the latest version.' d='Modules.Connectato.Update'}</p>
  {else}
    <p>
      <span class="badge badge-info">{l s='Version %version% is available.' sprintf=['%version%' => $connectato.latest] d='Modules.Connectato.Update'}</span>
      <a href="{$connectato.release_url|escape:'htmlall':'UTF-8'}" target="_blank" rel="noopener noreferrer">{l s='Release notes' d='Modules.Connectato.Update'}</a>
    </p>
    {if $connectato.refusal}
      <p class="text-muted">{$connectato.refusal|escape:'htmlall':'UTF-8'}</p>
    {elseif !$connectato.allowed}
      <p class="text-muted">{l s='The profile of this employee may not update modules.' d='Modules.Connectato.Update'}</p>
    {else}
      <div class="panel-footer">
        <form method="post" action="{$connectato.form_action|escape:'htmlall':'UTF-8'}" class="form-inline">
          <input type="hidden" name="connectato_token" value="{$connectato.form_token|escape:'htmlall':'UTF-8'}">
          <input type="hidden" name="connectato_panel" value="{$connectato.panel|escape:'htmlall':'UTF-8'}">
          <button type="submit" name="connectato_action" value="update" class="btn btn-primary"
            onclick="return confirm('{l s='Replace the module files with version %version%?' sprintf=['%version%' => $connectato.latest] d='Modules.Connectato.Update' js=1}');">
            {l s='Update to version %version%' sprintf=['%version%' => $connectato.latest] d='Modules.Connectato.Update'}
          </button>
        </form>
      </div>
    {/if}
  {/if}
</div>
