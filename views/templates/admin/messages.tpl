{foreach $connectato.messages as $message}
  <div class="alert alert-{$message[0]|escape:'htmlall':'UTF-8'}">{$message[1]|escape:'htmlall':'UTF-8'}</div>
{/foreach}
