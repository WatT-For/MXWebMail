<!-- Modales config par schéma (plugins/<name>/ et templates/<name>/config.schema.json) -->
<!-- Hors du conteneur visible:tab() : sinon changer d'onglet masquerait la modale mais garderait le backdrop -->
<?php
$cm = ['id' => 'plugin-config-modal', 'obs' => 'editingPlugin',
	'title' => 'admin.plugin_config',
	'name' => '<span data-bind="text: $root.pluginLabel($data)"></span>'
		. ' <code class="text-muted small" data-bind="text: name,'
		. ' visible: $root.pluginLabel($data) !== name"></code>',
	'save' => 'savePluginConfig'];
require $partial('_config_modal');

$cm = ['id' => 'theme-config-modal', 'obs' => 'editingTheme',
	'title' => 'admin.theme_config',
	'name' => '<span data-bind="text: name"></span>',
	'save' => 'saveThemeConfig'];
require $partial('_config_modal');
?>

<!-- Modale domaine (création/édition) -->
<div class="modal fade" id="domain-modal" tabindex="-1" data-bind="with: editingDomain">
	<div class="modal-dialog modal-lg modal-dialog-scrollable">
		<div class="modal-content">
			<div class="modal-header">
				<h5 class="modal-title" data-bind="text: id ? $root.t('admin.edit_domain', { name: name }) : $root.t('admin.new_domain')"></h5>
				<button type="button" class="btn-close" data-bs-dismiss="modal"></button>
			</div>
			<div class="modal-body">
				<!-- ko toast: { value: error, variant: 'danger' } --><!-- /ko -->
				<ul class="nav nav-tabs mb-3">
					<li class="nav-item"><a class="nav-link" href="#"
						data-bind="css:{active: $root.domainModalTab()==='general'}, click: () => $root.domainModalTab('general')"><?= $t('common.general') ?></a></li>
					<li class="nav-item"><a class="nav-link" href="#"
						data-bind="css:{active: $root.domainModalTab()==='imap'}, click: () => $root.domainModalTab('imap')">IMAP</a></li>
					<li class="nav-item"><a class="nav-link" href="#"
						data-bind="css:{active: $root.domainModalTab()==='smtp'}, click: () => $root.domainModalTab('smtp')">SMTP</a></li>
					<li class="nav-item"><a class="nav-link" href="#"
						data-bind="css:{active: $root.domainModalTab()==='sieve'}, click: () => $root.domainModalTab('sieve')">Sieve</a></li>
				</ul>

				<!-- Général -->
				<div data-bind="visible: $root.domainModalTab()==='general'" style="display:none">
					<div class="row align-items-center mb-2">
						<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('common.name') ?></label>
						<div class="col-md-8">
							<input class="form-control form-control-sm" placeholder="<?= $t('admin.domain_placeholder') ?>" data-bind="value: name">
						</div>
					</div>
					<div class="row align-items-center mb-2">
						<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('admin.active') ?></label>
						<div class="col-md-8">
							<div class="form-check form-switch"><input class="form-check-input" type="checkbox" data-bind="checked: active"></div>
						</div>
					</div>
					<div class="row align-items-center mb-2">
						<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('admin.whitelist_login') ?>
							<i class="fa-regular fa-circle-question help-icon" tabindex="0" data-bind="tooltip: 'admin.whitelist_login_help'"></i></label>
						<div class="col-md-8">
							<input class="form-control form-control-sm" placeholder="*@domain.tld admin@x.tld" data-bind="value: opt_whitelist">
						</div>
					</div>
					<div class="row align-items-center mb-2">
						<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('admin.secondary_only') ?>
							<i class="fa-regular fa-circle-question help-icon" tabindex="0" data-bind="tooltip: 'admin.secondary_only_help'"></i></label>
						<div class="col-md-8">
							<div class="form-check form-switch"><input class="form-check-input" type="checkbox" data-bind="checked: opt_secondary_only"></div>
						</div>
					</div>
					<div class="row align-items-center mb-2">
						<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('admin.oauth_provider') ?>
							<i class="fa-regular fa-circle-question help-icon" tabindex="0" data-bind="tooltip: 'admin.oauth_provider_help'"></i></label>
						<div class="col-md-8">
							<select class="form-select form-select-sm" data-bind="value: opt_oauth">
								<option value=""><?= $t('common.none') ?></option>
								<?php foreach (\MXWebMail\Service\OAuthService::providerLabels() as $slug => $label): ?>
								<option value="<?= $slug ?>"><?= htmlspecialchars($label) ?></option>
								<?php endforeach; ?>
							</select>
						</div>
					</div>
				</div>

				<!-- IMAP -->
				<div data-bind="visible: $root.domainModalTab()==='imap'" style="display:none">
					<div class="row align-items-center mb-2">
						<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('admin.imap_host') ?></label>
						<div class="col-md-8"><input class="form-control form-control-sm" data-bind="value: imap_host"></div>
					</div>
					<div class="row align-items-center mb-2">
						<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('admin.port') ?></label>
						<div class="col-md-8"><input class="form-control form-control-sm" type="number" min="1" max="65535" data-bind="value: imap_port"></div>
					</div>
					<div class="row align-items-center mb-2">
						<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('admin.encryption') ?></label>
						<div class="col-md-8">
							<select class="form-select form-select-sm" data-bind="value: imap_encryption">
								<option value="ssl">SSL</option><option value="tls">STARTTLS</option><option value="none"><?= $t('common.none') ?></option>
							</select>
						</div>
					</div>
					<div class="row align-items-center mb-2">
						<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('admin.imap_timeout') ?>
							<i class="fa-regular fa-circle-question help-icon" tabindex="0" data-bind="tooltip: 'admin.imap_timeout_help'"></i></label>
						<div class="col-md-8"><input class="form-control form-control-sm" type="number" min="0" data-bind="value: opt_imap_timeout"></div>
					</div>
					<div class="row align-items-center mb-2">
						<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('admin.imap_disabled_caps') ?>
							<i class="fa-regular fa-circle-question help-icon" tabindex="0" data-bind="tooltip: 'admin.imap_disabled_caps_help'"></i></label>
						<div class="col-md-8"><input class="form-control form-control-sm" placeholder="SORT, THREAD, METADATA" data-bind="value: opt_imap_disabled_capabilities"></div>
					</div>
					<div class="row align-items-center mb-2">
						<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('admin.imap_short_login') ?>
							<i class="fa-regular fa-circle-question help-icon" tabindex="0" data-bind="tooltip: 'admin.imap_short_login_help'"></i></label>
						<div class="col-md-8">
							<div class="form-check form-switch"><input class="form-check-input" type="checkbox" data-bind="checked: opt_imap_shortLogin"></div>
						</div>
					</div>
					<div class="row align-items-center mb-2">
						<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('admin.imap_lower_login') ?>
							<i class="fa-regular fa-circle-question help-icon" tabindex="0" data-bind="tooltip: 'admin.imap_lower_login_help'"></i></label>
						<div class="col-md-8">
							<div class="form-check form-switch"><input class="form-check-input" type="checkbox" data-bind="checked: opt_imap_lowerLogin"></div>
						</div>
					</div>
				</div>

				<!-- SMTP -->
				<div data-bind="visible: $root.domainModalTab()==='smtp'" style="display:none">
					<div class="row align-items-center mb-2">
						<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('admin.smtp_host') ?></label>
						<div class="col-md-8"><input class="form-control form-control-sm" data-bind="value: smtp_host"></div>
					</div>
					<div class="row align-items-center mb-2">
						<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('admin.port') ?></label>
						<div class="col-md-8"><input class="form-control form-control-sm" type="number" min="1" max="65535" data-bind="value: smtp_port"></div>
					</div>
					<div class="row align-items-center mb-2">
						<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('admin.encryption') ?></label>
						<div class="col-md-8">
							<select class="form-select form-select-sm" data-bind="value: smtp_encryption">
								<option value="ssl">SSL</option><option value="tls">STARTTLS</option><option value="none"><?= $t('common.none') ?></option>
							</select>
						</div>
					</div>
					<div class="row align-items-center mb-2">
						<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('admin.smtp_timeout') ?>
							<i class="fa-regular fa-circle-question help-icon" tabindex="0" data-bind="tooltip: 'admin.smtp_timeout_help'"></i></label>
						<div class="col-md-8"><input class="form-control form-control-sm" type="number" min="0" data-bind="value: opt_smtp_timeout"></div>
					</div>
					<div class="row align-items-center mb-2">
						<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('admin.smtp_auth') ?>
							<i class="fa-regular fa-circle-question help-icon" tabindex="0" data-bind="tooltip: 'admin.smtp_auth_help'"></i></label>
						<div class="col-md-8">
							<div class="form-check form-switch"><input class="form-check-input" type="checkbox" data-bind="checked: opt_smtp_useAuth"></div>
						</div>
					</div>
				</div>

				<!-- Sieve -->
				<div data-bind="visible: $root.domainModalTab()==='sieve'" style="display:none">
					<div class="row align-items-center mb-2">
						<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('admin.sieve_host') ?></label>
						<div class="col-md-8"><input class="form-control form-control-sm" data-bind="value: sieve_host"></div>
					</div>
					<div class="row align-items-center mb-2">
						<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('admin.port') ?></label>
						<div class="col-md-8"><input class="form-control form-control-sm" type="number" min="1" max="65535" data-bind="value: sieve_port"></div>
					</div>
					<div class="row align-items-center mb-2">
						<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('admin.encryption') ?>
							<i class="fa-regular fa-circle-question help-icon" tabindex="0" data-bind="tooltip: 'admin.sieve_encryption_help'"></i></label>
						<div class="col-md-8">
							<select class="form-select form-select-sm" data-bind="value: opt_sieve_encryption">
								<option value=""><?= $t('admin.sieve_auto') ?></option>
								<option value="ssl"><?= $t('admin.sieve_ssl') ?></option>
								<option value="tls"><?= $t('admin.sieve_tls') ?></option>
								<option value="none"><?= $t('admin.sieve_none') ?></option>
							</select>
						</div>
					</div>
				</div>
			</div>
			<div class="modal-footer">
				<button class="btn btn-sm btn-outline-secondary" data-bind="click: $root.detectDomain"><?= $t('admin.detect') ?></button>
				<button class="btn btn-sm btn-outline-secondary" data-bind="click: $root.testDomain"><?= $t('admin.test_connection') ?></button>
				<button class="btn btn-sm btn-outline-secondary ms-auto" data-bs-dismiss="modal"><?= $t('common.cancel') ?></button>
				<button class="btn btn-sm btn-primary" data-bind="click: $root.saveDomain"><?= $t('common.save') ?></button>
			</div>
		</div>
	</div>
</div>
