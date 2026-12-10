	<!-- Utilisateur : page détail (#/users/<id>[/<tab>], détail GET /api/admin/users/{id}) -->
	<div data-bind="visible: tab()==='users' && userDetailId()" style="display:none">
		<div class="d-flex align-items-center gap-2 mb-3">
			<a class="btn btn-sm btn-outline-secondary" href="#/users">
				<i class="fa-solid fa-arrow-left"></i> <?= $t('common.back') ?></a>
			<h5 class="mb-0" data-bind="with: editingUser">
				<?= $t('admin.user_edit') ?> <code data-bind="text: username"></code></h5>
		</div>
		<div class="text-center text-muted py-4" data-bind="visible: !editingUser()" style="display:none">
			<i class="fa-solid fa-rotate fa-spin"></i>
		</div>
		<div data-bind="with: editingUser">
			<!-- ko toast: { value: error, variant: 'danger' } --><!-- /ko -->
			<ul class="nav nav-tabs mb-3">
				<li class="nav-item"><a class="nav-link" data-bind="attr:{href:'#/users/'+id+'/profile'}, css:{active: $root.userDetailTab()==='profile'}"><?= $t('admin.user_tab_profile') ?></a></li>
				<li class="nav-item"><a class="nav-link" data-bind="attr:{href:'#/users/'+id+'/settings'}, css:{active: $root.userDetailTab()==='settings'}"><?= $t('admin.user_tab_settings') ?></a></li>
				<li class="nav-item"><a class="nav-link" data-bind="attr:{href:'#/users/'+id+'/accounts'}, css:{active: $root.userDetailTab()==='accounts'}"><?= $t('admin.user_accounts') ?></a></li>
				<li class="nav-item"><a class="nav-link" data-bind="attr:{href:'#/users/'+id+'/sessions'}, css:{active: $root.userDetailTab()==='sessions'}"><?= $t('admin.user_sessions') ?></a></li>
			</ul>

			<!-- Profil -->
			<div data-bind="visible: $root.userDetailTab()==='profile'" style="display:none">
				<div class="row align-items-center mb-2">
					<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('settings.display_name') ?></label>
					<div class="col-md-8"><input class="form-control form-control-sm" data-bind="value: display_name"></div>
				</div>
				<div class="row align-items-center mb-2">
					<label class="col-md-4 col-form-label col-form-label-sm">Admin <i class="fa-regular fa-circle-question help-icon" tabindex="0"
						data-bind="tooltip: 'admin.user_is_admin_help'"></i></label>
					<div class="col-md-8">
						<div class="form-check form-switch"><input class="form-check-input" type="checkbox" data-bind="checked: is_admin"></div>
					</div>
				</div>
				<div class="row align-items-center mb-2">
					<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('admin.user_disabled') ?> <i class="fa-regular fa-circle-question help-icon" tabindex="0"
						data-bind="tooltip: 'admin.user_disabled_help'"></i></label>
					<div class="col-md-8">
						<div class="form-check form-switch"><input class="form-check-input" type="checkbox" data-bind="checked: disabled"></div>
					</div>
				</div>
				<div class="row align-items-center mb-2">
					<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('admin.user_created') ?></label>
					<div class="col-md-8"><span class="text-muted small" data-bind="text: $root.fmtTs(created_at)"></span></div>
				</div>
				<div class="row align-items-center mb-3">
					<label class="col-md-4 col-form-label col-form-label-sm"><?= $t('admin.last_login') ?></label>
					<div class="col-md-8"><span class="text-muted small" data-bind="text: $root.fmtTs(last_login_at)"></span></div>
				</div>
				<button class="btn btn-primary btn-sm" data-bind="click: $root.saveUser"><?= $t('common.save') ?></button>
				<hr>
				<button class="btn btn-outline-danger btn-sm" data-bind="click: () => $root.deleteUser($data)">
					<i class="fa-solid fa-trash"></i> <?= $t('admin.user_delete') ?></button>
			</div>

			<!-- Paramètres utilisateur (user_settings - schéma partagé user_defaults) -->
			<div data-bind="visible: $root.userDetailTab()==='settings'" style="display:none">
				<div class="row" data-bind="template: {name:'fields-tpl', foreach: settingsFields}"></div>
				<button class="btn btn-primary btn-sm" data-bind="click: $root.saveUserSettings"><?= $t('common.save') ?></button>
				<button class="btn btn-outline-warning btn-sm" data-bind="click: $root.resetUserSettings"><?= $t('admin.user_settings_reset') ?></button>
			</div>

			<!-- Sessions "Rester connecté" + déconnexion forcée -->
			<div data-bind="visible: $root.userDetailTab()==='sessions'" style="display:none">
				<div class="d-flex justify-content-end mb-2">
					<button class="btn btn-sm btn-outline-danger" data-bind="click: $root.revokeUserSessions">
						<i class="fa-solid fa-power-off"></i> <?= $t('admin.session_revoke_all') ?></button>
				</div>
				<div class="text-muted small" data-bind="visible: !$root.userSessions().length" style="display:none">
					<?= $t('admin.sessions_empty') ?></div>
				<table class="table table-sm align-middle" data-bind="visible: $root.userSessions().length">
					<thead class="table-light"><tr>
						<th><?= $t('admin.session_agent') ?></th><th>IP</th>
						<th><?= $t('admin.session_last_used') ?></th>
						<th><?= $t('admin.session_expires') ?></th><th></th></tr></thead>
					<tbody data-bind="foreach: $root.userSessions">
						<tr>
							<td class="text-truncate" style="max-width:220px" data-bind="text: agent || '-'"></td>
							<td class="text-nowrap small" data-bind="text: ip || last_ip || '-'"></td>
							<td class="text-nowrap small" data-bind="text: $root.fmtTs(last_used_at)"></td>
							<td class="text-nowrap small" data-bind="text: $root.fmtDate(expires_at)"></td>
							<td class="text-end"><button class="btn btn-sm btn-icon btn-outline-danger"
								data-bind="click: $root.deleteUserSession"><i class="fa-solid fa-trash"></i></button></td>
						</tr>
					</tbody>
				</table>
			</div>

			<!-- Comptes IMAP liés + identités d'envoi -->
			<div data-bind="visible: $root.userDetailTab()==='accounts'" style="display:none">
				<div class="text-muted small" data-bind="visible: !accounts.length" style="display:none">
					<?= $t('admin.user_no_accounts') ?></div>
				<div data-bind="foreach: accounts">
					<div class="card mb-3"><div class="card-body">
						<div class="d-flex justify-content-between align-items-center mb-2">
							<div>
								<strong data-bind="text: email"></strong>
								<span class="badge text-bg-primary ms-1" data-bind="visible: Number(is_default)" style="display:none"><?= $t('settings.default') ?></span>
							</div>
							<button class="btn btn-sm btn-icon btn-outline-danger"
								data-bind="visible: !Number(is_default), click: $root.deleteUserAccount, tooltip: 'common.delete'" style="display:none">
								<i class="fa-solid fa-trash"></i></button>
						</div>
						<table class="table table-sm align-middle mb-2">
							<thead><tr><th><?= $t('common.name') ?></th><th>Email</th><th>Reply-To</th><th><?= $t('settings.default') ?></th><th></th></tr></thead>
							<tbody data-bind="foreach: $root.identitiesFor($data)">
								<tr>
									<td data-bind="text: name"></td>
									<td data-bind="text: email"></td>
									<td data-bind="text: reply_to"></td>
									<td><i class="fa-solid fa-check text-success" data-bind="visible: Number(is_default)" style="display:none"></i></td>
									<td class="text-end">
										<button class="btn btn-sm btn-icon btn-outline-secondary" data-bind="click: $root.defaultUserIdentity, tooltip: 'settings.default'"><i class="fa-solid fa-star"></i></button>
										<button class="btn btn-sm btn-icon btn-outline-secondary" data-bind="click: (i) => $root.editUserIdentity($parent, i), tooltip: 'admin.user_edit'"><i class="fa-solid fa-pen"></i></button>
										<button class="btn btn-sm btn-icon btn-outline-danger" data-bind="click: $root.deleteUserIdentity, tooltip: 'common.delete'"><i class="fa-solid fa-trash"></i></button>
									</td>
								</tr>
							</tbody>
						</table>
						<button class="btn btn-sm btn-outline-secondary" data-bind="click: (a) => $root.editUserIdentity(a, null)">
							<i class="fa-solid fa-plus"></i> <?= $t('common.add') ?></button>
					</div></div>
				</div>
				<!-- Formulaire identité (création/édition, HTML source pour la signature) -->
				<div class="card" data-bind="visible: $root.editingUserIdentity" style="display:none">
					<div class="card-body" data-bind="with: $root.editingUserIdentity">
						<h6><?= $t('settings.identities') ?></h6>
						<div class="row g-2">
							<div class="col-md-4"><input class="form-control form-control-sm" placeholder="<?= $t('settings.display_name') ?>" data-bind="value: name"></div>
							<div class="col-md-4"><input class="form-control form-control-sm" placeholder="Email" data-bind="value: email"></div>
							<div class="col-md-4"><input class="form-control form-control-sm" placeholder="<?= $t('settings.reply_to_opt') ?>" data-bind="value: reply_to"></div>
							<div class="col-md-4"><input class="form-control form-control-sm" placeholder="BCC" data-bind="value: bcc"></div>
							<div class="col-12">
								<label class="form-label small mb-1"><?= $t('settings.signature') ?></label>
								<textarea class="form-control form-control-sm font-monospace" rows="3" spellcheck="false" data-bind="value: signature"></textarea>
							</div>
						</div>
						<div class="mt-2">
							<button class="btn btn-primary btn-sm" data-bind="click: $root.saveUserIdentity"><?= $t('common.save') ?></button>
							<button class="btn btn-link btn-sm" data-bind="click: () => $root.editingUserIdentity(null)"><?= $t('common.cancel') ?></button>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>

