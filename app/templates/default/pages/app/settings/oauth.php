		<!-- Applications OAuth2 (identifiants d'app par utilisateur) -->
		<div data-bind="visible: tab()==='oauthapps'" style="display:none">
			<div class="d-flex justify-content-between mb-2">
				<h5><?= $t('settings.oauth_apps') ?></h5>
				<button class="btn btn-sm btn-primary" data-bind="click: addOauthApp,
					visible: oauthProviders().length" style="display:none">
					<i class="fa-solid fa-plus"></i> <?= $t('settings.oauth_add') ?></button>
			</div>
			<p class="text-muted small"><?= $t('settings.oauth_apps_help') ?></p>
			<div class="alert alert-info" data-bind="visible: !oauthProviders().length" style="display:none"><?= $t('settings.oauth_apps_none') ?></div>
			<div class="mb-2 small" data-bind="visible: oauthProviders().length" style="display:none">
				<?= $t('settings.oauth_redirect_uri') ?> : <code data-bind="text: oauthRedirectUri"></code>
			</div>
			<table class="table table-hover table-sm align-middle" data-bind="visible: oauthApps().length" style="display:none">
				<thead class="table-light"><tr>
					<th>Provider</th><th>Client ID</th><th><?= $t('settings.oauth_tenant') ?></th>
					<th><?= $t('settings.oauth_accounts') ?></th><th></th>
				</tr></thead>
				<tbody data-bind="foreach: oauthApps">
					<tr>
						<td data-bind="text: $parent.oauthProviderLabel(provider)"></td>
						<td class="font-monospace" data-bind="text: client_id"></td>
						<td data-bind="text: tenant"></td>
						<td><span class="badge text-bg-secondary" data-bind="text: accounts"></span></td>
						<td class="text-end">
							<button class="btn btn-sm btn-icon btn-outline-secondary" data-bind="click: $parent.editOauthApp"><i class="fa-solid fa-pen"></i></button>
							<button class="btn btn-sm btn-icon btn-outline-danger" data-bind="click: $parent.deleteOauthApp"><i class="fa-solid fa-trash"></i></button>
						</td>
					</tr>
				</tbody>
			</table>
		</div>

