<?php
/**
 * Read XMP packets and remove GPS/location properties.
 *
 * @package Menagerie
 */

declare(strict_types=1);

namespace Menagerie\Metadata;

if (! defined('ABSPATH')) {
	exit;
}

final class XmpCodec {
	/**
	 * @return list<array{name: string, value: string, gps: bool}>|null Null when the packet cannot be parsed.
	 */
	public static function read(string $xmp): ?array {
		$dom = self::load($xmp);
		if ($dom === null) {
			return self::normalize($xmp) === '' ? [] : null;
		}

		$fields = [];
		$xpath  = new \DOMXPath($dom);
		$nodes  = $xpath->query('//*');
		if ($nodes === false) {
			return null;
		}
		foreach ($nodes as $node) {
			if (! $node instanceof \DOMElement) {
				continue;
			}
			if ($node->hasAttributes()) {
				foreach ($node->attributes ?? [] as $attr) {
					if (! $attr instanceof \DOMAttr || strtolower($attr->prefix) === 'xmlns' || strtolower($attr->name) === 'xmlns') {
						continue;
					}
					$local = $attr->localName !== '' ? $attr->localName : $attr->name;
					$fields[] = [
						'name'  => $attr->name,
						'value' => $attr->value,
						'gps'   => self::is_location_name($local),
					];
				}
			}
			$local = $node->localName !== '' ? $node->localName : $node->nodeName;
			$text  = trim($node->textContent);
			if ($text === '' && ! self::is_location_name($local)) {
				continue;
			}
			$fields[] = [
				'name'  => $node->nodeName,
				'value' => $text,
				'gps'   => self::is_location_name($local) || self::node_has_location_descendant($node),
			];
		}
		return $fields;
	}

	public static function has_location(string $xmp): bool {
		$fields = self::read($xmp);
		if ($fields === null) {
			return true;
		}
		foreach ($fields as $field) {
			if (! empty($field['gps']) && ( trim((string) $field['value']) !== '' || self::is_location_name(self::local_name((string) $field['name'])) )) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @return string|null Cleaned packet, original packet when already clean, or null when unsafe.
	 */
	public static function strip_location(string $xmp): ?string {
		$normalized = self::normalize($xmp);
		if ($normalized === '') {
			return $xmp;
		}
		$dom = self::load($xmp);
		if ($dom === null) {
			return null;
		}
		if (! self::document_has_location($dom)) {
			return $xmp;
		}

		self::remove_location_nodes($dom);
		if (self::document_has_location($dom)) {
			return null;
		}

		$xml = $dom->saveXML();
		if (! is_string($xml) || $xml === '') {
			return null;
		}
		$cleaned = self::read($xml);
		if ($cleaned === null) {
			return null;
		}
		foreach ($cleaned as $field) {
			if (! empty($field['gps'])) {
				return null;
			}
		}
		return $xml;
	}

	public static function is_location_name(string $local): bool {
		$local = strtolower($local);
		if (str_starts_with($local, 'gps')) {
			return true;
		}
		return in_array(
			$local,
			[
				'locationcreated',
				'locationshown',
				'city',
				'state',
				'country',
				'countrycode',
				'location',
				'sublocation',
			],
			true
		);
	}

	private static function load(string $xmp): ?\DOMDocument {
		$xml = self::normalize($xmp);
		if ($xml === '' || ! class_exists(\DOMDocument::class)) {
			return null;
		}
		$dom = new \DOMDocument();
		$previous = libxml_use_internal_errors(true);
		$loaded = $dom->loadXML($xml, LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($previous);
		return $loaded ? $dom : null;
	}

	private static function document_has_location(\DOMDocument $dom): bool {
		$xpath = new \DOMXPath($dom);
		$nodes = $xpath->query('//*');
		if ($nodes === false) {
			return true;
		}
		foreach ($nodes as $node) {
			if (! $node instanceof \DOMElement) {
				continue;
			}
			$local = $node->localName !== '' ? $node->localName : $node->nodeName;
			if (self::is_location_name($local)) {
				return true;
			}
			if ($node->hasAttributes()) {
				foreach ($node->attributes ?? [] as $attr) {
					if (! $attr instanceof \DOMAttr) {
						continue;
					}
					$attr_local = $attr->localName !== '' ? $attr->localName : $attr->name;
					if (self::is_location_name($attr_local)) {
						return true;
					}
				}
			}
		}
		return false;
	}

	private static function remove_location_nodes(\DOMDocument $dom): void {
		$xpath = new \DOMXPath($dom);
		$nodes = $xpath->query('//*');
		if ($nodes === false) {
			return;
		}
		$remove = [];
		foreach ($nodes as $node) {
			if (! $node instanceof \DOMElement) {
				continue;
			}
			$local = $node->localName !== '' ? $node->localName : $node->nodeName;
			if (self::is_location_name($local)) {
				$remove[] = $node;
				continue;
			}
			if (! $node->hasAttributes()) {
				continue;
			}
			$drop = [];
			foreach ($node->attributes ?? [] as $attr) {
				if (! $attr instanceof \DOMAttr) {
					continue;
				}
				$attr_local = $attr->localName !== '' ? $attr->localName : $attr->name;
				if (self::is_location_name($attr_local)) {
					$drop[] = $attr;
				}
			}
			foreach ($drop as $attr) {
				if ($attr->namespaceURI) {
					$node->removeAttributeNS($attr->namespaceURI, $attr->localName !== '' ? $attr->localName : $attr->name);
				} else {
					$node->removeAttribute($attr->name);
				}
			}
		}
		foreach ($remove as $node) {
			$node->parentNode?->removeChild($node);
		}
	}

	private static function node_has_location_descendant(\DOMElement $node): bool {
		foreach ($node->childNodes as $child) {
			if (! $child instanceof \DOMElement) {
				continue;
			}
			$local = $child->localName !== '' ? $child->localName : $child->nodeName;
			if (self::is_location_name($local) || self::node_has_location_descendant($child)) {
				return true;
			}
		}
		return false;
	}

	private static function local_name(string $name): string {
		$pos = strrpos($name, ':');
		return $pos === false ? $name : substr($name, $pos + 1);
	}

	private static function normalize(string $xmp): string {
		$start = strpos($xmp, '<');
		if ($start === false) {
			return '';
		}
		$end = strrpos($xmp, '>');
		if ($end === false || $end < $start) {
			return substr($xmp, $start);
		}
		return substr($xmp, $start, $end - $start + 1);
	}
}
