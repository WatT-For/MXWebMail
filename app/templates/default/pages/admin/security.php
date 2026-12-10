	<!-- Sécurité -->
	<div data-bind="visible: tab()==='security'" style="display:none">
		<h5><?= $t('admin.security') ?></h5>
		<ul class="nav nav-tabs mb-3">
			<li class="nav-item"><a class="nav-link" href="#/security/account"
				data-bind="css:{active: subtabs.security()==='account'}"><?= $t('admin.subtab.account') ?></a></li>
			<!-- Sous-onglets déclarés par les plugins (hook admin.mounts + "tab") -->
			<!-- ko foreach: adminTabsIn('security') -->
			<li class="nav-item"><a class="nav-link"
				data-bind="attr: { href: '#/security/' + $data.tab },
					css: { active: $root.subtabs.security() === $data.tab },
					text: $root.t($data.label || $data.tab)"></a></li>
			<!-- /ko -->
			<li class="nav-item"><a class="nav-link" href="#/security/access"
				data-bind="css:{active: subtabs.security()==='access'}"><?= $t('admin.subtab.access') ?></a></li>
			<li class="nav-item"><a class="nav-link" href="#/security/headers"
				data-bind="css:{active: subtabs.security()==='headers'}"><?= $t('admin.subtab.headers') ?></a></li>
			<li class="nav-item"><a class="nav-link" href="#/security/tls"
				data-bind="css:{active: subtabs.security()==='tls'}"><?= $t('admin.subtab.tls') ?></a></li>
		</ul>

		<div data-bind="visible: subtabs.security()==='account'" style="display:none">
			<div class="card mb-3"><div class="card-body">
				<div class="row" data-bind="template: {name:'fields-tpl', foreach: fieldsIn('security','account')}"></div>
				<button class="btn btn-primary btn-sm" data-bind="click: saveAccount"><?= $t('common.save') ?></button>
				<hr>
				<h6><?= $t('admin.change_password') ?></h6>
				<div class="row g-2 align-items-center">
					<div class="col-md-4"><input class="form-control form-control-sm" type="password" placeholder="<?= $t('admin.new_password') ?>" autocomplete="new-password" data-bind="value: newPass"></div>
					<div class="col-md-4"><input class="form-control form-control-sm" type="password" placeholder="<?= $t('admin.password_confirm') ?>" autocomplete="new-password" data-bind="value: newPass2"></div>
				</div>
				<div class="form-text mt-1"><?= $t('admin.change_password_hint') ?></div>
			</div></div>
			<!-- Blocs inline déclarés par les plugins (hook admin.mounts, sans "tab") -->
			<!-- ko foreach: adminMountsIn('security-account') -->
				<!-- ko if: $root.pluginEnabled($data.plugin) -->
				<div data-bind="pluginMount: { js: $data.js, plugin: $data.plugin, admin: true }"></div>
				<!-- /ko -->
			<!-- /ko -->
		</div>

		<!-- Contenu des sous-onglets déclarés par les plugins -->
		<!-- ko foreach: adminTabsIn('security') -->
		<div data-bind="visible: $root.subtabs.security() === $data.tab" style="display:none">
			<div data-bind="pluginMount: { js: $data.js, plugin: $data.plugin, admin: true }"></div>
		</div>
		<!-- /ko -->

		<div data-bind="visible: subtabs.security()==='access'" style="display:none">
			<div class="card"><div class="card-body">
				<div class="row align-items-center mb-2">
					<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('admin.your_ip') ?></label>
					<div class="col-md-8">
						<code data-bind="text: settings() && settings().ip"></code>
						<button class="btn btn-link btn-sm" data-bind="click: addMyIp"><?= $t('admin.add_to_whitelist') ?></button>
					</div>
				</div>
				<div class="row" data-bind="template: {name:'fields-tpl', foreach: fieldsIn('security','access')}"></div>
				<button class="btn btn-primary btn-sm" data-bind="click: () => saveSection('security')"><?= $t('common.save') ?></button>
			</div></div>
		</div>

		<div data-bind="visible: subtabs.security()==='headers'" style="display:none">
			<div class="card"><div class="card-body">
				<div class="row" data-bind="template: {name:'fields-tpl', foreach: fieldsIn('security','headers')}"></div>
				<button class="btn btn-primary btn-sm" data-bind="click: () => saveSection('security')"><?= $t('common.save') ?></button>
			</div></div>
		</div>

		<div data-bind="visible: subtabs.security()==='tls'" style="display:none">
			<div class="card"><div class="card-body">
				<div class="row" data-bind="template: {name:'fields-tpl', foreach: fieldsIn('security','tls')}"></div>
				<button class="btn btn-primary btn-sm" data-bind="click: () => saveSection('security')"><?= $t('common.save') ?></button>
			</div></div>
		</div>
	</div>

