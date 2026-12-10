		<!-- Onglet Sessions (jetons "se souvenir de moi") -->
		<div data-bind="visible: tab()==='sessions'" style="display:none">
			<h5><?= $t('settings.sessions') ?></h5>
			<p class="text-muted small"><?= $t('settings.sessions_help') ?></p>
			<table class="table table-hover table-sm align-middle" data-bind="visible: sessions().length" style="display:none">
				<thead class="table-light"><tr>
					<th><?= $t('settings.session_agent') ?></th>
					<th><?= $t('settings.session_ip') ?></th>
					<th><?= $t('settings.session_created') ?></th>
					<th><?= $t('settings.session_last_used') ?></th>
					<th></th>
				</tr></thead>
				<tbody data-bind="foreach: sessions">
					<tr>
						<td class="text-truncate" style="max-width:280px">
							<span data-bind="text: agent || '-'"></span>
							<span class="badge text-bg-primary ms-1" style="display:none" data-bind="visible: current"><?= $t('settings.session_current') ?></span>
						</td>
						<td class="small text-nowrap" data-bind="text: last_ip || ip || '-'"></td>
						<td class="small" data-bind="text: $parent.fmtTs(created_at)"></td>
						<td class="small" data-bind="text: last_used_at ? $parent.fmtTs(last_used_at) : '-'"></td>
						<td class="text-end text-nowrap">
							<button class="btn btn-sm btn-icon btn-outline-secondary" data-bind="click: $parent.showSession, tooltip: 'settings.session_details'"><i class="fa-solid fa-circle-info"></i></button>
							<button class="btn btn-sm btn-icon btn-outline-danger" data-bind="click: $parent.deleteSession, tooltip: 'common.delete'"><i class="fa-solid fa-trash"></i></button>
						</td>
					</tr>
				</tbody>
			</table>
			<p class="text-muted small" data-bind="visible: !sessions().length" style="display:none"><?= $t('settings.sessions_none') ?></p>
			<button class="btn btn-sm btn-outline-danger" style="display:none" data-bind="click: revokeOtherSessions, visible: sessions().length > 1"><?= $t('settings.sessions_revoke_others') ?></button>
