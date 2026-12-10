<?php
declare(strict_types=1);

namespace MXWebMail\Service;

/**
 * Serialisation des messages MailSo vers les payloads JSON de l'application.
 * Methodes pures extraites de MailService (lot 6, sous-lot 1) : aucune
 * connexion, aucun etat, aucune dependance a App - le rendu est determine
 * uniquement par le message MailSo fourni.
 */
final class MessagePresenter
{
	public static function flagsOf(\MailSo\Mail\Message $msg): array
	{
		return $msg->jsonSerialize()['flags'] ?? [];
	}

	public static function messageMeta(\MailSo\Mail\Message $msg): array
	{
		$d = $msg->jsonSerialize();
		$flags = $d['flags'] ?? [];
		return [
			'uid'       => $d['uid'],
			'folder'    => $d['folder'],
			'subject'   => $d['subject'],
			'from'      => $d['from'],
			'date'      => $d['dateTimestamp'],
			'size'      => $d['size'],
			'isSeen'    => in_array('\seen', $flags, true),
			'isFlagged' => in_array('\flagged', $flags, true),
			'isAnswered'=> in_array('\answered', $flags, true),
			'isForwarded' => in_array('$forwarded', $flags, true),
			'isDraft'   => in_array('\draft', $flags, true),
			'hasAttach' => !empty($d['attachments']),
			'encrypted' => !empty($d['encrypted']),
			'isSpam'    => !empty($d['isSpam']),
			'spamScore' => $d['spamScore'] ?? 0,
			'isJunk'    => in_array('$junk', $flags, true),
			'threads'      => $d['threads'] ?? [],
			'threadUnseen' => $d['threadUnseen'] ?? [],
		];
	}

	/** Cibles List-Unsubscribe (+ one-click RFC 8058) lues dans les en-têtes
	 *  du message : {mailto, url, post} ou null si absent. */
	public static function parseUnsubscribe(?\MailSo\Mime\HeaderCollection $h): ?array
	{
		if (!$h) {
			return null;
		}
		$raw = $h->ValueByName(\MailSo\Mime\Enumerations\Header::LIST_UNSUBSCRIBE);
		if ($raw === '') {
			return null;
		}
		$mailto = null; $url = null;
		preg_match_all('/<([^>]+)>/', $raw, $m);
		foreach ($m[1] ?? [] as $target) {
			if (stripos($target, 'mailto:') === 0 && $mailto === null) {
				$mailto = $target;
			} elseif (preg_match('#^https?://#i', $target) && $url === null) {
				$url = $target;
			}
		}
		if (!$mailto && !$url) {
			return null;
		}
		return [
			'mailto' => $mailto,
			'url'    => $url,
			'post'   => stripos($h->ValueByName(\MailSo\Mime\Enumerations\Header::LIST_UNSUBSCRIBE_POST), 'List-Unsubscribe=One-Click') !== false,
		];
	}

	/** Métadonnées PJ aplaties - partagé par messageFull et attachmentMeta. */
	public static function attachmentsOf(\MailSo\Mail\Message $msg): array
	{
		$d = $msg->jsonSerialize();
		$attachments = [];
		foreach ($d['attachments'] ?? [] as $att) {
			// Attachment est JsonSerializable : (array) exposerait les props
			// privées sous des clés mangled ("\0Class\0prop") - toutes les
			// métadonnées (mimeIndex, cId, fileName) deviendraient null.
			$attObj = $att instanceof \MailSo\Mail\Attachment ? $att : null;
			$att = is_array($att) ? $att
				: ($att instanceof \JsonSerializable ? $att->jsonSerialize() : (array) $att);
			$attachments[] = [
				'name'      => $att['fileName'] ?? 'piece-jointe',
				'mime'      => $att['mimeType'] ?? 'application/octet-stream',
				'size'      => $att['estimatedSize'] ?? 0,
				'mimeIndex' => $att['mimeIndex'] ?? '',
				'cid'       => $att['cId'] ?? null,
				'location'  => $att['contentLocation'] ?? null,
				'isInline'  => $att['isInline'] ?? false,
				// CTE du BODYSTRUCTURE : permet à MessageMimeStream de
				// sauter le FETCH BODY[x.MIME] (décision BINARY/PEEK).
				'encoding'  => $attObj ? $attObj->ContentTransferEncoding() : null,
			];
		}
		return $attachments;
	}

	public static function messageFull(\MailSo\Mail\Message $msg): array
	{
		$d = $msg->jsonSerialize();
		return array_merge(self::messageMeta($msg), [
			'to'          => $d['to'],
			'cc'          => $d['cc'],
			'bcc'         => $d['bcc'],
			'replyTo'     => $d['replyTo'],
			'bodyHtml'    => $d['html'] ?? '',
			'bodyPlain'   => $d['plain'] ?? '',
			'attachments' => self::attachmentsOf($msg),
			'messageId'   => $d['messageId'] ?? '',
			'inReplyTo'   => $d['inReplyTo'] ?? '',
			'references'  => $d['references'] ?? '',
			'draftInfo'   => $d['draftInfo'] ?? null,
			'pgpEncrypted'=> $d['pgpEncrypted'] ?? null,
			'pgpSigned'   => $d['pgpSigned'] ?? null,
			'smimeSigned' => $d['smimeSigned'] ?? null,
			// Accusé de réception demandé (RFC 3798) + déjà honoré ($MDNSent).
			'dispositionTo' => trim((string) ($msg->Headers
				?->ValueByName(\MailSo\Mime\Enumerations\Header::DISPOSITION_NOTIFICATION_TO) ?? '')),
			'mdnSent'     => in_array('$mdnsent', $d['flags'] ?? [], true),
			'unsubscribe' => self::parseUnsubscribe($msg->Headers ?? null),
		]);
	}

}
