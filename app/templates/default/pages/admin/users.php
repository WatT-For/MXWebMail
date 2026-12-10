	<!-- Utilisateurs : liste (#/users) -->
	<div data-bind="visible: tab()==='users' && !userDetailId()" style="display:none">
		<div class="d-flex justify-content-between align-items-center mb-2">
			<h5><?= $t('admin.users') ?></h5>
			<div class="d-flex align-items-center gap-2">
				<input class="form-control form-control-sm" style="max-width:260px"
					placeholder="<?= $t('admin.search_users') ?>"
					data-bind="value: userSearch, valueUpdate: 'input'">
				<button class="btn btn-sm btn-icon btn-outline-secondary" type="button"
					data-bind="click: loadUsers, disable: usersBusy, tooltip: 'common.refresh'">
					<i class="fa-solid fa-rotate" data-bind="css:{'fa-spin': usersBusy}"></i>
				</button>
			</div>
		</div>
		<div class="small text-muted mb-2" data-bind="text: $root.t('admin.users_summary', userStats())"></div>
		<table class="table table-hover table-sm align-middle">
			<thead class="table-light"><tr>
				<th>Email</th><th><?= $t('common.name') ?></th>
				<th><?= $t('admin.user_accounts') ?></th><th>Admin</th>
				<th><?= $t('admin.status') ?></th>
				<th><?= $t('admin.last_login') ?></th><th><?= $t('admin.user_created') ?></th><th></th>
			</tr></thead>
			<tbody data-bind="foreach: filteredUsers">
				<tr>
					<td data-bind="text: username"></td>
					<td data-bind="text: display_name"></td>
					<td><span class="badge text-bg-secondary" data-bind="text: accounts_count || 0"></span></td>
					<td><i class="fa-solid" data-bind="css: Number(is_admin) ? 'fa-check text-success' : 'fa-xmark text-muted'"></i></td>
					<td><span class="badge text-bg-danger" data-bind="visible: Number(disabled), text: $root.t('admin.user_disabled')" style="display:none"></span></td>
					<td data-bind="text: $root.fmtTs(last_login_at)"></td>
					<td data-bind="text: $root.fmtDate(created_at)"></td>
					<td class="text-end">
						<button class="btn btn-sm btn-icon btn-outline-secondary" data-bind="click: $parent.editUser, tooltip: 'admin.user_edit'"><i class="fa-solid fa-pen"></i></button>
						<button class="btn btn-sm btn-icon btn-outline-danger" data-bind="click: $parent.deleteUser, tooltip: 'common.delete'"><i class="fa-solid fa-trash"></i></button>
					</td>
				</tr>
			</tbody>
		</table>
	</div>

