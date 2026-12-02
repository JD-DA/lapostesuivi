{**
* @author    debuss-a <alexandre@common-services.com>
* @copyright Copyright (c) 2018 Common-Services
* @license   CC BY-SA 4.0
*}

<div class="tab-pane d-print-block fade" id="lapostesuiviTabContent" role="tabpanel" aria-labelledby="lapostesuiviTab">
    <div class="card card-details">
        <div class="card-header d-none d-print-block">La Poste Suivi</div>
        <div class="card-body">
            {if $lps_tracking->id && $lps_tracking->status}
                <table class="table">
                    <thead>
                        <tr>
                            <th>{l s='Tracking number' mod='lapostesuivi'}</th>
                            <th>{l s='Last update' mod='lapostesuivi'}</th>
                            <th>{l s='Status' mod='lapostesuivi'}</th>
                            <th>{l s='Details' mod='lapostesuivi'}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>{$lps_tracking->code|escape:'htmlall':'UTF-8'}</td>
                            <td>{$lps_tracking->date|date_format:'%d/%m/%Y'|escape:'htmlall':'UTF-8'}</td>
                            <td>{$lps_tracking->status|escape:'htmlall':'UTF-8'}</td>
                            <td>{$lps_tracking->message|escape:'htmlall':'UTF-8'}</td>
                            <td class="text-right">
                                <a href="{$lps_tracking->link|escape:'htmlall':'UTF-8'}" class="btn btn-outline-secondary btn-sm" target="_blank" rel="noopener noreferrer">
                                    <i class="material-icons">open_in_new</i>
                                    {l s='Track' mod='lapostesuivi'}
                                </a>
                            </td>
                        </tr>
                    </tbody>
                </table>
            {else}
                <p class="text-center text-muted mb-0">{l s='No tracking.' mod='lapostesuivi'}</p>
            {/if}
        </div>
    </div>
</div>
