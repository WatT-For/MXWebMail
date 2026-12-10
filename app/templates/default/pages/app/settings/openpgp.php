		<!-- OpenPGP : keyring utilisateur -->
		<div data-bind="visible: tab()==='pgp'" style="display:none">
			<h5>OpenPGP</h5>
			<p class="text-muted small"><?= $t('settings.pgp_help') ?></p>
			<ul class="nav nav-tabs mb-3">
				<li class="nav-item"><a class="nav-link" href="#/@settings/pgp/keys"
					data-bind="css:{active: pgpTab()==='keys'}"><?= $t('settings.pgp_keys') ?></a></li>
				<li class="nav-item"><a class="nav-link" href="#/@settings/pgp/import"
					data-bind="css:{active: pgpTab()==='import'}"><?= $t('settings.import_key') ?></a></li>
			</ul>
			<div data-bind="visible: pgpTab()==='keys'" style="display:none">
				<table class="table table-hover table-sm align-middle">
					<thead class="table-light"><tr><th>Email</th><th><?= $t('settings.type') ?></th><th></th></tr></thead>
					<tbody data-bind="foreach: pgpKeys">
						<tr>
							<td data-bind="text: email"></td>
							<td data-bind="text: Number(is_private) ? $root.t('settings.key_private') : $root.t('settings.key_public')"></td>
							<td class="text-end">
								<button class="btn btn-sm btn-icon btn-outline-danger" data-bind="click: $parent.deletePgpKey"><i class="fa-solid fa-trash"></i></button>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
			<div data-bind="visible: pgpTab()==='import'" style="display:none">
				<div class="card"><div class="card-body">
					<div class="row g-2 mb-2">
						<div class="col-md-8"><input class="form-control form-control-sm" placeholder="<?= $t('settings.key_email') ?>" data-bind="value: pgpEmail"></div>
						<div class="col-md-4 d-flex align-items-center">
							<div class="form-check">
								<input class="form-check-input" type="checkbox" id="pgp-priv" data-bind="checked: pgpPrivate">
								<label class="form-check-label" for="pgp-priv"><?= $t('settings.key_private') ?></label>
							</div>
						</div>
					</div>
					<textarea class="form-control font-monospace" rows="6" spellcheck="false"
						placeholder="-----BEGIN PGP PUBLIC KEY BLOCK-----"
						data-bind="value: pgpArmored"></textarea>
					<button class="btn btn-primary btn-sm mt-2" data-bind="click: savePgpKey"><?= $t('settings.import') ?></button>
				</div></div>
			</div>
		</div>

