{* Oura payment method settings (processor_params) *}
<div class="control-group">
    <label class="control-label" for="oura_api_base">API base URL:</label>
    <div class="controls">
        <input type="text" id="oura_api_base" name="payment_data[processor_params][api_base]" value="{$processor_params.api_base|default:"https://api.ourapayment.com"}" placeholder="https://api.ourapayment.com" />
    </div>
</div>
<div class="control-group">
    <label class="control-label" for="oura_secret_key">Secret API key:</label>
    <div class="controls">
        <input type="password" autocomplete="new-password" id="oura_secret_key" name="payment_data[processor_params][secret_key]" value="{$processor_params.secret_key}" />
    </div>
</div>
<div class="control-group">
    <label class="control-label" for="oura_webhook_secret">Webhook secret:</label>
    <div class="controls">
        <input type="password" autocomplete="new-password" id="oura_webhook_secret" name="payment_data[processor_params][webhook_secret]" value="{$processor_params.webhook_secret}" />
    </div>
</div>
<div class="control-group">
    <label class="control-label" for="oura_methods">Methods (csv):</label>
    <div class="controls">
        <input type="text" id="oura_methods" name="payment_data[processor_params][methods]" value="{if $processor_params.methods}{$processor_params.methods}{else}esewa,khalti,fonepay{/if}" />
    </div>
</div>
