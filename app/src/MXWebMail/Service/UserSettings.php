<?php
declare(strict_types=1);

namespace MXWebMail\Service;

use MXWebMail\Config\Config;
use MXWebMail\Validation\Rule;

/**
 * Reglages utilisateur : whitelist des cles inscriptibles, validation non
 * fatale et ecriture. Extrait de App (lot 5, S1b) - App conserve les
 * delegations publiques (API des plugins et des controleurs). Les services
 * paresseux d'App sont injectes en closures pour ne pas tirer le conteneur.
 */
final class UserSettings
{
	/**
	 * $settings : closure renvoyant le SettingRepository ; $themes : closure
	 * renvoyant le ThemeManager ; $allowedHookKeys : closure renvoyant les
	 * cles collectees via le hook "settings.allowed".
	 */
	public function __construct(
		private readonly Config $config,
		private readonly \Closure $settings,
		private readonly \Closure $themes,
		private readonly \Closure $allowedHookKeys,
	) {
	}

	/** Whitelist : cles user_defaults + hook settings.allowed, hors plugin.* */
	public function allowedKeys(): array
	{
		$allowed = array_keys($this->config->section('user_defaults'));
		foreach (($this->allowedHookKeys)() as $keys) {
			$allowed = array_merge($allowed, (array) $keys);
		}
		return array_filter($allowed,
			fn($k) => is_string($k) && !str_starts_with($k, 'plugin.'));
	}

	/**
	 * Ecriture de reglages utilisateur : whitelist + validation - cle non
	 * autorisee ou valeur hors bornes = ignoree, jamais stockee.
	 */
	public function save(int $userId, array $input): void
	{
		$allowed = $this->allowedKeys();
		foreach ($input as $key => $value) {
			$key = (string) $key;
			if (!in_array($key, $allowed, true)) {
				continue;
			}
			[$ok, $v] = $this->check($key, $value);
			if ($ok) {
				($this->settings)()->set($userId, $key, $v);
			}
		}
	}

	/** Regles de validation des cles user_defaults. */
	public function rules(): array
	{
		return array_map(fn($d) => $d['rule'], $this->defs());
	}

	/**
	 * Declaration unique des cles user_defaults : regle de validation +
	 * metadonnees UI (label/options/help = cles i18n). L'ordre suit le
	 * rendu du panneau admin.
	 */
	public function defs(): array
	{
		return [
			'messages_per_page' => ['rule' => 'int:5:200',
				'label' => 'admin.f.user_defaults.messages_per_page'],
			'list_sort' => ['rule' => 'enum:REVERSE DATE,DATE,ARRIVAL,REVERSE ARRIVAL,FROM,REVERSE FROM,TO,REVERSE TO,CC,SUBJECT,REVERSE SUBJECT,SIZE,REVERSE SIZE',
				'label' => 'admin.f.user_defaults.list_sort',
				'options' => [
					'REVERSE DATE' => 'app.sort.date_desc', 'DATE' => 'app.sort.date_asc',
					'FROM' => 'app.sort.from', 'TO' => 'app.sort.to',
					'SUBJECT' => 'app.sort.subject',
					'REVERSE SIZE' => 'app.sort.size_desc', 'SIZE' => 'app.sort.size_asc',
				]],
			'view_images' => ['rule' => 'enum:ask,match,always',
				'label' => 'admin.f.user_defaults.view_images',
				'options' => ['ask' => 'settings.view_images.ask', 'match' => 'settings.view_images.match',
					'always' => 'settings.view_images.always'],
				'help' => 'admin.f.user_defaults.view_images_help'],
			'mdn_mode' => ['rule' => 'enum:ask,never',
				'label' => 'settings.mdn_mode',
				'options' => ['ask' => 'settings.mdn_mode.ask', 'never' => 'settings.mdn_mode.never'],
				'help' => 'settings.mdn_mode_help'],
			'msg_default_action' => ['rule' => 'enum:reply,reply_all',
				'label' => 'admin.f.user_defaults.msg_default_action',
				'options' => ['reply' => 'app.reply', 'reply_all' => 'app.reply_all']],
			'mark_read_delay' => ['rule' => 'int:0:300',
				'label' => 'admin.f.user_defaults.mark_read_delay'],
			'compose_autosave' => ['rule' => 'int:0:300',
				'label' => 'settings.compose_autosave',
				'help' => 'settings.compose_autosave_help'],
			'autologout' => ['rule' => 'int:0:1440',
				'label' => 'admin.f.user_defaults.autologout'],
			'list_refresh' => ['rule' => 'int:0:60',
				'label' => 'admin.f.user_defaults.list_refresh',
				'help' => 'admin.f.user_defaults.list_refresh_help'],
			'notify_new_mail' => ['rule' => 'bool',
				'label' => 'admin.f.user_defaults.notify_new_mail',
				'help' => 'admin.f.user_defaults.notify_new_mail_help'],
			'contacts_autosave' => ['rule' => 'bool',
				'label' => 'admin.f.user_defaults.contacts_autosave',
				'help' => 'admin.f.user_defaults.contacts_autosave_help'],
			'folder_pane_width' => ['rule' => 'int:140:600',
				'label' => 'admin.f.user_defaults.folder_pane_width',
				'help' => 'admin.f.user_defaults.folder_pane_width_help'],
			'message_pane_width' => ['rule' => 'int:200:800',
				'label' => 'admin.f.user_defaults.message_pane_width',
				'help' => 'admin.f.user_defaults.message_pane_width_help'],
			'layout' => ['rule' => 'enum:horizontal,vertical',
				'label' => 'admin.f.user_defaults.layout',
				'options' => ['horizontal' => 'settings.layout.horizontal',
					'vertical' => 'settings.layout.vertical']],
			'message_pane_height' => ['rule' => 'int:120:1200',
				'label' => 'admin.f.user_defaults.message_pane_height',
				'help' => 'admin.f.user_defaults.message_pane_height_help'],
			'compose_modal_width' => ['rule' => 'int:0:3000',
				'label' => 'admin.f.user_defaults.compose_modal_width',
				'help' => 'admin.f.user_defaults.compose_modal_width_help'],
			'empty_trash_on_logout' => ['rule' => 'bool',
				'label' => 'admin.f.user_defaults.empty_trash_on_logout'],
			'empty_junk_on_logout' => ['rule' => 'bool',
				'label' => 'admin.f.user_defaults.empty_junk_on_logout'],
			'list_threads' => ['rule' => 'bool',
				'label' => 'admin.f.user_defaults.list_threads'],
			'after_delete' => ['rule' => 'enum:next,prev,close',
				'label' => 'admin.f.user_defaults.after_delete',
				'options' => ['next' => 'settings.after_delete.next', 'prev' => 'settings.after_delete.prev',
					'close' => 'settings.after_delete.close'],
				'help' => 'admin.f.user_defaults.after_delete_help'],
			'keyboard_shortcuts' => ['rule' => 'bool',
				'label' => 'admin.f.user_defaults.keyboard_shortcuts',
				'help' => 'admin.f.user_defaults.keyboard_shortcuts_help'],
			'compose_modal_height' => ['rule' => 'int:0:3000',
				'label' => 'admin.f.user_defaults.compose_modal_height',
				'help' => 'admin.f.user_defaults.compose_modal_height_help'],
			'identity_modal_width' => ['rule' => 'int:0:3000',
				'label' => 'admin.f.user_defaults.identity_modal_width',
				'help' => 'admin.f.user_defaults.identity_modal_width_help'],
			'identity_modal_height' => ['rule' => 'int:0:3000',
				'label' => 'admin.f.user_defaults.identity_modal_height',
				'help' => 'admin.f.user_defaults.identity_modal_height_help'],
			'theme' => ['rule' => 'key', 'label' => 'settings.theme'],
		];
	}

	/**
	 * Validation non fatale d'une valeur de reglage utilisateur.
	 * Retourne [accepte, valeur normalisee] :
	 * - null en entree = suppression de la cle (toujours accepte) ;
	 * - theme : existence + autorisation (isSelectable, plus strict que 'key') ;
	 * - cle sans regle (plugins via "settings.allowed") : scalaire accepte ;
	 * - valeur non scalaire ou hors bornes : rejetee, jamais stockee.
	 */
	public function check(string $key, mixed $value): array
	{
		if ($value === null) {
			return [true, null];
		}
		if ($key === 'theme') {
			return ($this->themes)()->isSelectable((string) $value)
				? [true, (string) $value] : [false, null];
		}
		$rule = $this->rules()[$key] ?? null;
		if ($rule === null) {
			return [is_scalar($value), $value];
		}
		return Rule::check($rule, $value);
	}
}
