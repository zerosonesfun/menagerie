#!/usr/bin/env python3
"""Build complete menagerie-{locale}.po/.mo files from languages/menagerie.pot."""

from __future__ import annotations

import re
import subprocess
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
POT = ROOT / "languages" / "menagerie.pot"
LANG_DIR = ROOT / "languages"

# msgid -> { locale: msgstr }
# Locales: es_ES, fr_FR, de_DE, nl_NL, ru_RU, zh_CN, ja
T: dict[str, dict[str, str]] = {}


def add(en: str, **langs: str) -> None:
	T[en] = langs


add(
	"https://github.com/zerosonesfun/menagerie",
	es_ES="https://github.com/zerosonesfun/menagerie",
	fr_FR="https://github.com/zerosonesfun/menagerie",
	de_DE="https://github.com/zerosonesfun/menagerie",
	nl_NL="https://github.com/zerosonesfun/menagerie",
	ru_RU="https://github.com/zerosonesfun/menagerie",
	zh_CN="https://github.com/zerosonesfun/menagerie",
	ja="https://github.com/zerosonesfun/menagerie",
)
add(
	"https://wilcosky.com",
	es_ES="https://wilcosky.com",
	fr_FR="https://wilcosky.com",
	de_DE="https://wilcosky.com",
	nl_NL="https://wilcosky.com",
	ru_RU="https://wilcosky.com",
	zh_CN="https://wilcosky.com",
	ja="https://wilcosky.com",
)
add(
	"Billy Wilcosky",
	es_ES="Billy Wilcosky",
	fr_FR="Billy Wilcosky",
	de_DE="Billy Wilcosky",
	nl_NL="Billy Wilcosky",
	ru_RU="Billy Wilcosky",
	zh_CN="Billy Wilcosky",
	ja="Billy Wilcosky",
)
add(
	"Modern formats, on-demand sizes, responsive delivery, JPEG fallbacks, and GPS privacy in one shared-hosting-friendly plugin.",
	es_ES="Formatos modernos, tamaños bajo demanda, entrega adaptable, alternativas JPEG y privacidad GPS en un solo plugin apto para hosting compartido.",
	fr_FR="Formats modernes, tailles à la demande, diffusion responsive, solutions JPEG de secours et confidentialité GPS dans une seule extension adaptée à l’hébergement mutualisé.",
	de_DE="Moderne Formate, Größen bei Bedarf, responsive Auslieferung, JPEG-Fallbacks und GPS-Datenschutz in einem Plugin, das auch für Shared Hosting geeignet ist.",
	nl_NL="Moderne formaten, formaten op aanvraag, responsive levering, JPEG-fallbacks en GPS-privacy in één plugin die geschikt is voor shared hosting.",
	ru_RU="Современные форматы, размеры по запросу, адаптивная выдача, JPEG-запасные варианты и защита GPS в одном плагине, подходящем для виртуального хостинга.",
	zh_CN="现代格式、按需尺寸、响应式交付、JPEG 回退和 GPS 隐私保护，全部集中在一个适合虚拟主机的插件中。",
	ja="最新フォーマット、オンデマンドサイズ、レスポンシブ配信、JPEG フォールバック、GPS プライバシーを、共用サーバー向けのひとつのプラグインにまとめました。",
)
add(
	"Invalid target format.",
	es_ES="Formato de destino no válido.",
	fr_FR="Format cible non valide.",
	de_DE="Ungültiges Zielformat.",
	nl_NL="Ongeldig doelformaat.",
	ru_RU="Недопустимый целевой формат.",
	zh_CN="无效的目标格式。",
	ja="無効な変換先形式です。",
)
add(
	"This host cannot encode %s.",
	es_ES="Este servidor no puede codificar %s.",
	fr_FR="Cet hébergeur ne peut pas encoder %s.",
	de_DE="Dieser Host kann %s nicht kodieren.",
	nl_NL="Deze host kan %s niet coderen.",
	ru_RU="Этот хост не может кодировать %s.",
	zh_CN="此主机无法编码 %s。",
	ja="このホストは %s をエンコードできません。",
)
add(
	"Unexpected error while converting this image.",
	es_ES="Error inesperado al convertir esta imagen.",
	fr_FR="Erreur inattendue lors de la conversion de cette image.",
	de_DE="Unerwarteter Fehler beim Konvertieren dieses Bildes.",
	nl_NL="Onverwachte fout bij het converteren van deze afbeelding.",
	ru_RU="Непредвиденная ошибка при преобразовании этого изображения.",
	zh_CN="转换此图片时发生意外错误。",
	ja="この画像の変換中に予期しないエラーが発生しました。",
)
add(
	"Attachment #%d",
	es_ES="Adjunto #%d",
	fr_FR="Média #%d",
	de_DE="Anhang #%d",
	nl_NL="Bijlage #%d",
	ru_RU="Вложение #%d",
	zh_CN="附件 #%d",
	ja="添付ファイル #%d",
)
add(
	"Unknown error.",
	es_ES="Error desconocido.",
	fr_FR="Erreur inconnue.",
	de_DE="Unbekannter Fehler.",
	nl_NL="Onbekende fout.",
	ru_RU="Неизвестная ошибка.",
	zh_CN="未知错误。",
	ja="不明なエラーです。",
)
add(
	"Image Converter",
	es_ES="Convertidor de imágenes",
	fr_FR="Convertisseur d’images",
	de_DE="Bildkonverter",
	nl_NL="Afbeeldingsconverter",
	ru_RU="Конвертер изображений",
	zh_CN="图片转换器",
	ja="画像コンバーター",
)
add(
	'Convert existing Media Library images to one format. Converter quality and "Convert when useful" follow Settings > Menagerie. GIF and SVG files are skipped. JPEG flattens transparency. When JPEG companion is enabled, AVIF/WebP conversions also generate JPEG companions (full and sized when enabled) as public files, not Media Library items. Images already in the target format are skipped.',
	es_ES="Convierte las imágenes existentes de la biblioteca de medios a un solo formato. La calidad del convertidor y “Convertir cuando sea útil” siguen Ajustes → Menagerie. Los archivos GIF y SVG se omiten. JPEG aplana la transparencia. Cuando el compañero JPEG está activado, las conversiones AVIF/WebP también generan compañeros JPEG (completos y por tamaño si está activado) como archivos públicos, no como elementos de la biblioteca de medios. Las imágenes que ya están en el formato de destino se omiten.",
	fr_FR="Convertit les images existantes de la médiathèque vers un format unique. La qualité du convertisseur et « Convertir si utile » suivent Réglages → Menagerie. Les fichiers GIF et SVG sont ignorés. Le JPEG aplatit la transparence. Lorsque le compagnon JPEG est activé, les conversions AVIF/WebP génèrent aussi des compagnons JPEG (plein format et tailles si activé) en fichiers publics, pas en éléments de la médiathèque. Les images déjà au format cible sont ignorées.",
	de_DE="Konvertiert vorhandene Mediathek-Bilder in ein Format. Konverterqualität und „Nur konvertieren, wenn sinnvoll“ folgen Einstellungen → Menagerie. GIF- und SVG-Dateien werden übersprungen. JPEG flacht Transparenz ab. Wenn der JPEG-Begleiter aktiviert ist, erzeugen AVIF/WebP-Konvertierungen auch JPEG-Begleiter (voll und in Zwischengrößen, falls aktiviert) als öffentliche Dateien, nicht als Mediathek-Einträge. Bilder, die bereits im Zielformat vorliegen, werden übersprungen.",
	nl_NL="Converteer bestaande mediabibliotheek-afbeeldingen naar één formaat. Converterkwaliteit en “Converteren wanneer nuttig” volgen Instellingen → Menagerie. GIF- en SVG-bestanden worden overgeslagen. JPEG vlakt transparantie af. Als JPEG-companion is ingeschakeld, genereren AVIF/WebP-conversies ook JPEG-companions (volledig en op formaat indien ingeschakeld) als openbare bestanden, geen mediabibliotheek-items. Afbeeldingen die al in het doelformaat staan, worden overgeslagen.",
	ru_RU="Преобразует существующие изображения медиатеки в один формат. Качество конвертера и «Преобразовывать, когда полезно» берутся из Настройки → Menagerie. GIF и SVG пропускаются. JPEG убирает прозрачность. Если JPEG-компаньон включён, преобразования в AVIF/WebP также создают JPEG-компаньоны (полный и размеры при включении) как публичные файлы, а не элементы медиатеки. Изображения, уже находящиеся в целевом формате, пропускаются.",
	zh_CN="将媒体库中的现有图片转换为一种格式。转换器质量以及“有益时才转换”遵循 设置 → Menagerie。会跳过 GIF 和 SVG。JPEG 会扁平化透明区域。启用 JPEG 配套时，AVIF/WebP 转换还会生成 JPEG 配套（完整及启用时的各尺寸）作为公开文件，而不是媒体库项目。已是目标格式的图片会跳过。",
	ja="メディアライブラリの既存画像を1つの形式に変換します。変換品質と「有用な場合に変換」は 設定 → Menagerie に従います。GIF と SVG はスキップされます。JPEG は透明度を平坦化します。JPEG コンパニオンが有効な場合、AVIF/WebP 変換では JPEG コンパニオン（フルおよび有効時は各サイズ）もメディアライブラリ項目ではなく公開ファイルとして生成されます。すでに変換先形式の画像はスキップされます。",
)
add(
	"This host cannot encode: %s. Those options are disabled. Check Tools > Site Health > Info > Media handling.",
	es_ES="Este servidor no puede codificar: %s. Esas opciones están desactivadas. Revisa Herramientas → Salud del sitio → Información → Gestión de medios.",
	fr_FR="Cet hébergeur ne peut pas encoder : %s. Ces options sont désactivées. Vérifiez Outils → Santé du site → Infos → Gestion des médias.",
	de_DE="Dieser Host kann nicht kodieren: %s. Diese Optionen sind deaktiviert. Prüfen Sie Werkzeuge → Website-Zustand → Info → Medienverarbeitung.",
	nl_NL="Deze host kan niet coderen: %s. Die opties zijn uitgeschakeld. Controleer Gereedschap → Sitegezondheid → Info → Mediaverwerking.",
	ru_RU="Этот хост не может кодировать: %s. Эти параметры отключены. Проверьте Инструменты → Здоровье сайта → Сведения → Обработка медиафайлов.",
	zh_CN="此主机无法编码：%s。这些选项已禁用。请查看 工具 → 站点健康 → 信息 → 媒体处理。",
	ja="このホストはエンコードできません: %s。それらのオプションは無効です。ツール → サイトヘルス → 情報 → メディア処理 を確認してください。",
)
add(
	"Convert to",
	es_ES="Convertir a",
	fr_FR="Convertir en",
	de_DE="Konvertieren nach",
	nl_NL="Converteren naar",
	ru_RU="Преобразовать в",
	zh_CN="转换为",
	ja="変換先",
)
add(
	"Convert library",
	es_ES="Convertir biblioteca",
	fr_FR="Convertir la médiathèque",
	de_DE="Mediathek konvertieren",
	nl_NL="Bibliotheek converteren",
	ru_RU="Преобразовать библиотеку",
	zh_CN="转换媒体库",
	ja="ライブラリを変換",
)
add(
	"No convertible formats are available on this host.",
	es_ES="No hay formatos convertibles disponibles en este servidor.",
	fr_FR="Aucun format convertible n’est disponible sur cet hébergeur.",
	de_DE="Auf diesem Host sind keine konvertierbaren Formate verfügbar.",
	nl_NL="Er zijn geen converteerbare formaten beschikbaar op deze host.",
	ru_RU="На этом хосте нет доступных форматов для преобразования.",
	zh_CN="此主机上没有可用的可转换格式。",
	ja="このホストでは変換可能な形式がありません。",
)
add(
	"Upload output is set to %s, but this server cannot encode that format. Chrome/Edge with client-side media processing can still convert in the browser; other browsers fall back to the server and may leave JPEG/PNG unchanged. Check Tools > Site Health > Info > Media handling.",
	es_ES="La salida de subida está configurada en %s, pero este servidor no puede codificar ese formato. Chrome/Edge con procesamiento de medios en el cliente aún pueden convertir en el navegador; otros navegadores recurren al servidor y pueden dejar JPEG/PNG sin cambios. Revisa Herramientas → Salud del sitio → Información → Gestión de medios.",
	fr_FR="La sortie d’envoi est réglée sur %s, mais ce serveur ne peut pas encoder ce format. Chrome/Edge avec le traitement média côté client peuvent encore convertir dans le navigateur ; les autres navigateurs basculent sur le serveur et peuvent laisser les JPEG/PNG inchangés. Vérifiez Outils → Santé du site → Infos → Gestion des médias.",
	de_DE="Die Upload-Ausgabe ist auf %s eingestellt, aber dieser Server kann dieses Format nicht kodieren. Chrome/Edge mit clientseitiger Medienverarbeitung können weiterhin im Browser konvertieren; andere Browser fallen auf den Server zurück und lassen JPEG/PNG möglicherweise unverändert. Prüfen Sie Werkzeuge → Website-Zustand → Info → Medienverarbeitung.",
	nl_NL="Uploaduitvoer staat op %s, maar deze server kan dat formaat niet coderen. Chrome/Edge met client-side mediaverwerking kunnen nog in de browser converteren; andere browsers vallen terug op de server en laten JPEG/PNG mogelijk ongewijzigd. Controleer Gereedschap → Sitegezondheid → Info → Mediaverwerking.",
	ru_RU="Выходной формат загрузки — %s, но этот сервер не может его кодировать. Chrome/Edge с клиентской обработкой медиа всё ещё могут преобразовывать в браузере; другие браузеры переходят на сервер и могут оставить JPEG/PNG без изменений. Проверьте Инструменты → Здоровье сайта → Сведения → Обработка медиафайлов.",
	zh_CN="上传输出已设为 %s，但此服务器无法编码该格式。支持客户端媒体处理的 Chrome/Edge 仍可在浏览器中转换；其他浏览器会回退到服务器，并可能保持 JPEG/PNG 不变。请查看 工具 → 站点健康 → 信息 → 媒体处理。",
	ja="アップロード出力は %s に設定されていますが、このサーバーはその形式をエンコードできません。クライアント側メディア処理対応の Chrome/Edge はブラウザで変換できます。他のブラウザはサーバーにフォールバックし、JPEG/PNG のままになる場合があります。ツール → サイトヘルス → 情報 → メディア処理 を確認してください。",
)
add(
	"This server cannot encode JPEG. JPEG companions and converter JPEG output will fail until GD or ImageMagick supports JPEG.",
	es_ES="Este servidor no puede codificar JPEG. Los compañeros JPEG y la salida JPEG del convertidor fallarán hasta que GD o ImageMagick admitan JPEG.",
	fr_FR="Ce serveur ne peut pas encoder le JPEG. Les compagnons JPEG et la sortie JPEG du convertisseur échoueront tant que GD ou ImageMagick ne prendront pas en charge le JPEG.",
	de_DE="Dieser Server kann JPEG nicht kodieren. JPEG-Begleiter und JPEG-Ausgabe des Konverters schlagen fehl, bis GD oder ImageMagick JPEG unterstützen.",
	nl_NL="Deze server kan JPEG niet coderen. JPEG-companions en JPEG-uitvoer van de converter mislukken totdat GD of ImageMagick JPEG ondersteunt.",
	ru_RU="Этот сервер не может кодировать JPEG. JPEG-компаньоны и JPEG-вывод конвертера будут сбоить, пока GD или ImageMagick не поддерживают JPEG.",
	zh_CN="此服务器无法编码 JPEG。在 GD 或 ImageMagick 支持 JPEG 之前，JPEG 配套和转换器的 JPEG 输出都会失败。",
	ja="このサーバーは JPEG をエンコードできません。GD または ImageMagick が JPEG に対応するまで、JPEG コンパニオンとコンバーターの JPEG 出力は失敗します。",
)
add(
	"This server may not decode %s. JPEG companions for those uploads may fail. Check Tools > Site Health > Info > Media handling.",
	es_ES="Este servidor puede no decodificar %s. Los compañeros JPEG de esas subidas pueden fallar. Revisa Herramientas → Salud del sitio → Información → Gestión de medios.",
	fr_FR="Ce serveur peut ne pas décoder %s. Les compagnons JPEG de ces envois peuvent échouer. Vérifiez Outils → Santé du site → Infos → Gestion des médias.",
	de_DE="Dieser Server kann %s möglicherweise nicht dekodieren. JPEG-Begleiter für diese Uploads können fehlschlagen. Prüfen Sie Werkzeuge → Website-Zustand → Info → Medienverarbeitung.",
	nl_NL="Deze server kan %s mogelijk niet decoderen. JPEG-companions voor die uploads kunnen mislukken. Controleer Gereedschap → Sitegezondheid → Info → Mediaverwerking.",
	ru_RU="Этот сервер может не декодировать %s. JPEG-компаньоны для таких загрузок могут не создаться. Проверьте Инструменты → Здоровье сайта → Сведения → Обработка медиафайлов.",
	zh_CN="此服务器可能无法解码 %s。这些上传的 JPEG 配套可能会失败。请查看 工具 → 站点健康 → 信息 → 媒体处理。",
	ja="このサーバーは %s をデコードできない可能性があります。それらのアップロードの JPEG コンパニオンは失敗する場合があります。ツール → サイトヘルス → 情報 → メディア処理 を確認してください。",
)
add(
	"Menagerie",
	es_ES="Menagerie",
	fr_FR="Menagerie",
	de_DE="Menagerie",
	nl_NL="Menagerie",
	ru_RU="Menagerie",
	zh_CN="Menagerie",
	ja="Menagerie",
)
add(
	"WordPress 7.1+ handles upload encoding and thumbnails. Menagerie adds JPEG companions for older browsers and social previews, plus Tools → Image Converter for bulk library conversion.",
	es_ES="WordPress 7.1+ gestiona la codificación de subidas y las miniaturas. Menagerie añade compañeros JPEG para navegadores antiguos y vistas previas sociales, además de Herramientas → Convertidor de imágenes para conversión masiva.",
	fr_FR="WordPress 7.1+ gère l’encodage des envois et les miniatures. Menagerie ajoute des compagnons JPEG pour les navigateurs plus anciens et les aperçus sociaux, plus Outils → Convertisseur d’images pour la conversion en masse.",
	de_DE="WordPress 7.1+ übernimmt Upload-Kodierung und Miniaturansichten. Menagerie fügt JPEG-Begleiter für ältere Browser und Social-Previews hinzu sowie Werkzeuge → Bildkonverter für die Massenkonvertierung.",
	nl_NL="WordPress 7.1+ regelt uploadcodering en miniaturen. Menagerie voegt JPEG-companions toe voor oudere browsers en sociale previews, plus Gereedschap → Afbeeldingsconverter voor bulkconversie.",
	ru_RU="WordPress 7.1+ обрабатывает кодирование загрузок и миниатюры. Menagerie добавляет JPEG-компаньоны для старых браузеров и соцсетей, а также Инструменты → Конвертер изображений для пакетного преобразования.",
	zh_CN="WordPress 7.1+ 负责上传编码和缩略图。Menagerie 为旧版浏览器和社交预览添加 JPEG 配套，并提供 工具 → 图片转换器 用于批量转换媒体库。",
	ja="WordPress 7.1+ がアップロードのエンコードとサムネイルを処理します。Menagerie は古いブラウザやソーシャルプレビュー向けの JPEG コンパニオンと、一括変換用の ツール → 画像コンバーター を追加します。",
)
add(
	"Upload output format",
	es_ES="Formato de salida al subir",
	fr_FR="Format de sortie à l’envoi",
	de_DE="Upload-Ausgabeformat",
	nl_NL="Uploaduitvoerformaat",
	ru_RU="Формат вывода при загрузке",
	zh_CN="上传输出格式",
	ja="アップロード出力形式",
)
add(
	"Keep as uploaded (WordPress default)",
	es_ES="Mantener como se subió (predeterminado de WordPress)",
	fr_FR="Conserver tel quel (défaut WordPress)",
	de_DE="Wie hochgeladen belassen (WordPress-Standard)",
	nl_NL="Behouden zoals geüpload (WordPress-standaard)",
	ru_RU="Оставить как загружено (по умолчанию WordPress)",
	zh_CN="保持上传原样（WordPress 默认）",
	ja="アップロードのまま（WordPress の既定）",
)
add(
	"Convert JPEG/PNG to WebP",
	es_ES="Convertir JPEG/PNG a WebP",
	fr_FR="Convertir JPEG/PNG en WebP",
	de_DE="JPEG/PNG nach WebP konvertieren",
	nl_NL="JPEG/PNG naar WebP converteren",
	ru_RU="Преобразовать JPEG/PNG в WebP",
	zh_CN="将 JPEG/PNG 转换为 WebP",
	ja="JPEG/PNG を WebP に変換",
)
add(
	"Convert JPEG/PNG to AVIF",
	es_ES="Convertir JPEG/PNG a AVIF",
	fr_FR="Convertir JPEG/PNG en AVIF",
	de_DE="JPEG/PNG nach AVIF konvertieren",
	nl_NL="JPEG/PNG naar AVIF converteren",
	ru_RU="Преобразовать JPEG/PNG в AVIF",
	zh_CN="将 JPEG/PNG 转换为 AVIF",
	ja="JPEG/PNG を AVIF に変換",
)
add(
	"Uses WordPress’s native image_editor_output_format filter. Client-side media processing (Chrome/Edge) and server uploads both honor this. Pair with JPEG companion below for older browsers and social previews.",
	es_ES="Usa el filtro nativo image_editor_output_format de WordPress. El procesamiento de medios en el cliente (Chrome/Edge) y las subidas al servidor lo respetan. Combínalo con el compañero JPEG de abajo para navegadores antiguos y vistas previas sociales.",
	fr_FR="Utilise le filtre natif image_editor_output_format de WordPress. Le traitement média côté client (Chrome/Edge) et les envois serveur le respectent. Associez-le au compagnon JPEG ci-dessous pour les navigateurs plus anciens et les aperçus sociaux.",
	de_DE="Nutzt den nativen WordPress-Filter image_editor_output_format. Clientseitige Medienverarbeitung (Chrome/Edge) und Server-Uploads berücksichtigen ihn. Kombinieren Sie ihn mit dem JPEG-Begleiter unten für ältere Browser und Social-Previews.",
	nl_NL="Gebruikt het native WordPress-filter image_editor_output_format. Client-side mediaverwerking (Chrome/Edge) en serveruploads respecteren dit. Combineer met de JPEG-companion hieronder voor oudere browsers en sociale previews.",
	ru_RU="Использует нативный фильтр WordPress image_editor_output_format. Клиентская обработка медиа (Chrome/Edge) и серверные загрузки его учитывают. Сочетайте с JPEG-компаньоном ниже для старых браузеров и соцсетей.",
	zh_CN="使用 WordPress 原生的 image_editor_output_format 过滤器。客户端媒体处理（Chrome/Edge）与服务器上传都会遵守。可与下方的 JPEG 配套配合，用于旧版浏览器和社交预览。",
	ja="WordPress 純正の image_editor_output_format フィルターを使用します。クライアント側メディア処理（Chrome/Edge）とサーバーアップロードの両方がこれに従います。古いブラウザやソーシャルプレビュー向けに、下の JPEG コンパニオンと併用してください。",
)
add(
	"JPEG companion",
	es_ES="Compañero JPEG",
	fr_FR="Compagnon JPEG",
	de_DE="JPEG-Begleiter",
	nl_NL="JPEG-companion",
	ru_RU="JPEG-компаньон",
	zh_CN="JPEG 配套",
	ja="JPEG コンパニオン",
)
add(
	"When an attachment is AVIF or WebP, generate a JPEG companion in uploads (not a Media Library item) for older browsers and social previews. Transparent areas are flattened onto the background color below.",
	es_ES="Cuando un adjunto es AVIF o WebP, genera un compañero JPEG en uploads (no un elemento de la biblioteca de medios) para navegadores antiguos y vistas previas sociales. Las áreas transparentes se aplanan sobre el color de fondo de abajo.",
	fr_FR="Lorsqu’un média est AVIF ou WebP, génère un compagnon JPEG dans uploads (pas un élément de la médiathèque) pour les navigateurs plus anciens et les aperçus sociaux. Les zones transparentes sont aplaties sur la couleur d’arrière-plan ci-dessous.",
	de_DE="Wenn ein Anhang AVIF oder WebP ist, wird ein JPEG-Begleiter in uploads erzeugt (kein Mediathek-Eintrag) für ältere Browser und Social-Previews. Transparente Bereiche werden auf die Hintergrundfarbe unten abgeflacht.",
	nl_NL="Als een bijlage AVIF of WebP is, genereer een JPEG-companion in uploads (geen mediabibliotheek-item) voor oudere browsers en sociale previews. Transparante gebieden worden afgevlakt op de achtergrondkleur hieronder.",
	ru_RU="Если вложение AVIF или WebP, создаёт JPEG-компаньон в uploads (не элемент медиатеки) для старых браузеров и соцсетей. Прозрачные области заливаются цветом фона ниже.",
	zh_CN="当附件为 AVIF 或 WebP 时，在 uploads 中生成 JPEG 配套（不是媒体库项目），供旧版浏览器和社交预览使用。透明区域会扁平化到下方的背景色上。",
	ja="添付ファイルが AVIF または WebP の場合、古いブラウザやソーシャルプレビュー向けに uploads 内へ JPEG コンパニオン（メディライブラリ項目ではありません）を生成します。透明部分は下の背景色で平坦化されます。",
)
add(
	"JPEG companion quality (1-100)",
	es_ES="Calidad del compañero JPEG (1-100)",
	fr_FR="Qualité du compagnon JPEG (1-100)",
	de_DE="JPEG-Begleiter-Qualität (1–100)",
	nl_NL="JPEG-companionkwaliteit (1-100)",
	ru_RU="Качество JPEG-компаньона (1–100)",
	zh_CN="JPEG 配套质量（1-100）",
	ja="JPEG コンパニオン品質（1〜100）",
)
add(
	"Default 75. Used only for companion JPEGs.",
	es_ES="Predeterminado 75. Solo se usa para los JPEG compañeros.",
	fr_FR="Par défaut 75. Utilisé uniquement pour les JPEG compagnons.",
	de_DE="Standard 75. Nur für Begleit-JPEGs.",
	nl_NL="Standaard 75. Alleen voor companion-JPEG’s.",
	ru_RU="По умолчанию 75. Только для JPEG-компаньонов.",
	zh_CN="默认 75。仅用于配套 JPEG。",
	ja="既定は 75。コンパニオン JPEG のみに使用します。",
)
add(
	"JPEG companion background",
	es_ES="Fondo del compañero JPEG",
	fr_FR="Arrière-plan du compagnon JPEG",
	de_DE="JPEG-Begleiter-Hintergrund",
	nl_NL="JPEG-companionachtergrond",
	ru_RU="Фон JPEG-компаньона",
	zh_CN="JPEG 配套背景",
	ja="JPEG コンパニオン背景",
)
add(
	"Hex color used when flattening transparency (default #ffffff).",
	es_ES="Color hexadecimal usado al aplanar la transparencia (predeterminado #ffffff).",
	fr_FR="Couleur hexadécimale utilisée pour aplatir la transparence (défaut #ffffff).",
	de_DE="Hex-Farbe beim Abflachen von Transparenz (Standard #ffffff).",
	nl_NL="Hex-kleur bij het afvlakken van transparantie (standaard #ffffff).",
	ru_RU="HEX-цвет при заливке прозрачности (по умолчанию #ffffff).",
	zh_CN="扁平化透明时使用的十六进制颜色（默认 #ffffff）。",
	ja="透明度を平坦化するときに使う HEX 色（既定 #ffffff）。",
)
add(
	"JPEG companion max long edge (px)",
	es_ES="Borde largo máximo del compañero JPEG (px)",
	fr_FR="Bord long max du compagnon JPEG (px)",
	de_DE="Max. lange Kante des JPEG-Begleiters (px)",
	nl_NL="Max. lange zijde JPEG-companion (px)",
	ru_RU="Макс. длинная сторона JPEG-компаньона (px)",
	zh_CN="JPEG 配套最长边（px）",
	ja="JPEG コンパニオン最長辺（px）",
)
add(
	"Cap the longest edge of companion JPEGs (default 2560).",
	es_ES="Limita el borde más largo de los JPEG compañeros (predeterminado 2560).",
	fr_FR="Limite le bord le plus long des JPEG compagnons (défaut 2560).",
	de_DE="Begrenzt die längste Kante der Begleit-JPEGs (Standard 2560).",
	nl_NL="Beperk de langste zijde van companion-JPEG’s (standaard 2560).",
	ru_RU="Ограничивает самую длинную сторону JPEG-компаньонов (по умолчанию 2560).",
	zh_CN="限制配套 JPEG 的最长边（默认 2560）。",
	ja="コンパニオン JPEG の最長辺を制限します（既定 2560）。",
)
add(
	"Sized JPEG companions",
	es_ES="Compañeros JPEG por tamaño",
	fr_FR="Compagnons JPEG par taille",
	de_DE="JPEG-Begleiter für Zwischengrößen",
	nl_NL="JPEG-companions per formaat",
	ru_RU="JPEG-компаньоны для размеров",
	zh_CN="各尺寸 JPEG 配套",
	ja="サイズ別 JPEG コンパニオン",
)
add(
	"Also generate JPEG companions for each intermediate size WordPress created for the attachment (used in picture fallback srcset).",
	es_ES="También genera compañeros JPEG para cada tamaño intermedio que WordPress creó para el adjunto (usado en el srcset de respaldo de picture).",
	fr_FR="Génère aussi des compagnons JPEG pour chaque taille intermédiaire créée par WordPress pour le média (utilisé dans le srcset de repli picture).",
	de_DE="Erzeugt auch JPEG-Begleiter für jede Zwischengröße, die WordPress für den Anhang erstellt hat (für picture-Fallback-srcset).",
	nl_NL="Genereer ook JPEG-companions voor elk tussenformaat dat WordPress voor de bijlage maakte (gebruikt in picture-fallback-srcset).",
	ru_RU="Также создаёт JPEG-компаньоны для каждого промежуточного размера вложения WordPress (для srcset запасного picture).",
	zh_CN="还为 WordPress 为该附件创建的每个中间尺寸生成 JPEG 配套（用于 picture 回退 srcset）。",
	ja="WordPress がその添付ファイル用に作成した各中間サイズの JPEG コンパニオンも生成します（picture フォールバックの srcset で使用）。",
)
add(
	"Automatic picture fallback",
	es_ES="Respaldo automático de picture",
	fr_FR="Repli picture automatique",
	de_DE="Automatischer picture-Fallback",
	nl_NL="Automatische picture-fallback",
	ru_RU="Автоматический запасной picture",
	zh_CN="自动 picture 回退",
	ja="自動 picture フォールバック",
)
add(
	"Wrap standard WordPress images that have a JPEG companion in a <picture> element so supporting browsers get AVIF/WebP and others get JPEG (with a JPEG srcset when sized companions exist).",
	es_ES="Envuelve las imágenes estándar de WordPress que tienen compañero JPEG en un elemento <picture> para que los navegadores compatibles reciban AVIF/WebP y los demás JPEG (con srcset JPEG si hay compañeros por tamaño).",
	fr_FR="Enveloppe les images WordPress standard ayant un compagnon JPEG dans un élément <picture> afin que les navigateurs compatibles reçoivent AVIF/WebP et les autres du JPEG (avec un srcset JPEG si des compagnons par taille existent).",
	de_DE="Umhüllt Standard-WordPress-Bilder mit JPEG-Begleiter in einem <picture>-Element, damit unterstützende Browser AVIF/WebP und andere JPEG erhalten (mit JPEG-srcset, wenn Größenbegleiter existieren).",
	nl_NL="Wikkel standaard WordPress-afbeeldingen met een JPEG-companion in een <picture>-element zodat ondersteunende browsers AVIF/WebP krijgen en anderen JPEG (met JPEG-srcset als er formaatcompanions zijn).",
	ru_RU="Оборачивает стандартные изображения WordPress с JPEG-компаньоном в элемент <picture>, чтобы поддерживающие браузеры получали AVIF/WebP, а остальные — JPEG (со srcset JPEG при наличии размерных компаньонов).",
	zh_CN="将带有 JPEG 配套的标准 WordPress 图片包裹在 <picture> 元素中，使支持的浏览器获得 AVIF/WebP，其他浏览器获得 JPEG（存在尺寸配套时带 JPEG srcset）。",
	ja="JPEG コンパニオンがある標準の WordPress 画像を <picture> 要素で包み、対応ブラウザには AVIF/WebP、それ以外には JPEG（サイズ別コンパニオンがある場合は JPEG の srcset）を届けます。",
)
add(
	"Open Graph uses JPEG companion",
	es_ES="Open Graph usa el compañero JPEG",
	fr_FR="Open Graph utilise le compagnon JPEG",
	de_DE="Open Graph nutzt JPEG-Begleiter",
	nl_NL="Open Graph gebruikt JPEG-companion",
	ru_RU="Open Graph использует JPEG-компаньон",
	zh_CN="Open Graph 使用 JPEG 配套",
	ja="Open Graph は JPEG コンパニオンを使用",
)
add(
	"Replace an existing og:image / Twitter image URL with the full-size JPEG companion when that URL maps to the attachment (SEO plugins, Jetpack, or other head output). If nothing else prints og:image, Menagerie adds one.",
	es_ES="Sustituye una URL og:image / imagen de Twitter existente por el compañero JPEG a tamaño completo cuando esa URL corresponde al adjunto (plugins SEO, Jetpack u otra salida en el head). Si nada más imprime og:image, Menagerie añade una.",
	fr_FR="Remplace une URL og:image / image Twitter existante par le compagnon JPEG pleine taille lorsque cette URL correspond au média (plugins SEO, Jetpack ou autre sortie dans le head). Si rien d’autre n’affiche og:image, Menagerie en ajoute une.",
	de_DE="Ersetzt eine vorhandene og:image- / Twitter-Bild-URL durch den vollständigen JPEG-Begleiter, wenn diese URL dem Anhang zugeordnet ist (SEO-Plugins, Jetpack oder andere Head-Ausgabe). Wenn nichts anderes og:image ausgibt, fügt Menagerie eines hinzu.",
	nl_NL="Vervangt een bestaande og:image- / Twitter-afbeeldings-URL door de JPEG-companion op volledige grootte wanneer die URL bij de bijlage hoort (SEO-plugins, Jetpack of andere head-output). Als niets anders og:image print, voegt Menagerie er een toe.",
	ru_RU="Заменяет существующий URL og:image / изображения Twitter полноразмерным JPEG-компаньоном, когда этот URL соответствует вложению (SEO-плагины, Jetpack или другой вывод в head). Если больше никто не выводит og:image, Menagerie добавляет свой.",
	zh_CN="当现有 og:image / Twitter 图片 URL 对应该附件时，将其替换为完整尺寸的 JPEG 配套（SEO 插件、Jetpack 或其他 head 输出）。如果没有其他地方输出 og:image，Menagerie 会添加一个。",
	ja="既存の og:image / Twitter 画像 URL がその添付ファイルに対応する場合、フルサイズの JPEG コンパニオンに置き換えます（SEO プラグイン、Jetpack、その他の head 出力）。他に og:image を出力するものがなければ、Menagerie が追加します。",
)
add(
	"Upload toasts",
	es_ES="Avisos de subida",
	fr_FR="Toasts d’envoi",
	de_DE="Upload-Toasts",
	nl_NL="Uploadtoasts",
	ru_RU="Уведомления о загрузке",
	zh_CN="上传提示",
	ja="アップロードトースト",
)
add(
	"Show toasts in the backend (admin)",
	es_ES="Mostrar avisos en el backend (admin)",
	fr_FR="Afficher les toasts dans le back-office (admin)",
	de_DE="Toasts im Backend (Admin) anzeigen",
	nl_NL="Toasts tonen in de backend (admin)",
	ru_RU="Показывать уведомления в админке",
	zh_CN="在后台（管理）显示提示",
	ja="バックエンド（管理画面）でトーストを表示",
)
add(
	"Turn on or off status messages after Media Library and block editor uploads.",
	es_ES="Activa o desactiva los mensajes de estado tras subidas en la biblioteca de medios y el editor de bloques.",
	fr_FR="Active ou désactive les messages d’état après les envois de la médiathèque et de l’éditeur de blocs.",
	de_DE="Statusmeldungen nach Uploads in Mediathek und Block-Editor ein- oder ausschalten.",
	nl_NL="Statusberichten na uploads in de mediabibliotheek en de blok-editor in- of uitschakelen.",
	ru_RU="Включает или отключает сообщения о статусе после загрузок в медиатеке и редакторе блоков.",
	zh_CN="开启或关闭媒体库和区块编辑器上传后的状态消息。",
	ja="メディアライブラリとブロックエディターへのアップロード後のステータスメッセージをオン/オフします。",
)
add(
	"Show toasts on the frontend",
	es_ES="Mostrar avisos en el frontend",
	fr_FR="Afficher les toasts sur le front",
	de_DE="Toasts im Frontend anzeigen",
	nl_NL="Toasts tonen op de frontend",
	ru_RU="Показывать уведомления на сайте",
	zh_CN="在前台显示提示",
	ja="フロントエンドでトーストを表示",
)
add(
	"Turn on or off status messages after front-end uploads (for users who can upload files).",
	es_ES="Activa o desactiva los mensajes de estado tras subidas en el frontend (para usuarios que pueden subir archivos).",
	fr_FR="Active ou désactive les messages d’état après les envois côté front (pour les utilisateurs pouvant envoyer des fichiers).",
	de_DE="Statusmeldungen nach Frontend-Uploads ein- oder ausschalten (für Benutzer, die Dateien hochladen dürfen).",
	nl_NL="Statusberichten na frontend-uploads in- of uitschakelen (voor gebruikers die bestanden mogen uploaden).",
	ru_RU="Включает или отключает сообщения после загрузок на сайте (для пользователей с правом загрузки файлов).",
	zh_CN="开启或关闭前台上传后的状态消息（面向可上传文件的用户）。",
	ja="フロントエンドのアップロード後のステータスメッセージをオン/オフします（ファイルをアップロードできるユーザー向け）。",
)
add(
	"Toast message text",
	es_ES="Texto de los avisos",
	fr_FR="Texte des toasts",
	de_DE="Toast-Nachrichtentext",
	nl_NL="Toastberichttekst",
	ru_RU="Текст уведомлений",
	zh_CN="提示文案",
	ja="トーストメッセージ文言",
)
add(
	"Optional. Leave a field blank to use the default (translated when a language pack is available). Max 500 characters each.",
	es_ES="Opcional. Deja un campo en blanco para usar el valor predeterminado (traducido si hay un paquete de idioma). Máx. 500 caracteres cada uno.",
	fr_FR="Facultatif. Laissez un champ vide pour utiliser la valeur par défaut (traduite si un pack de langue est disponible). Max. 500 caractères chacun.",
	de_DE="Optional. Feld leer lassen für den Standard (übersetzt, wenn ein Sprachpaket verfügbar ist). Je max. 500 Zeichen.",
	nl_NL="Optioneel. Laat een veld leeg voor de standaard (vertaald als er een taalpakket is). Max. 500 tekens per veld.",
	ru_RU="Необязательно. Оставьте поле пустым для значения по умолчанию (переводится при наличии языкового пакета). Макс. 500 символов каждое.",
	zh_CN="可选。留空则使用默认文案（有语言包时会翻译）。每项最多 500 个字符。",
	ja="任意。空欄のままにすると既定文（言語パックがあれば翻訳）を使います。各 500 文字まで。",
)
add(
	"Converted to AVIF",
	es_ES="Convertido a AVIF",
	fr_FR="Converti en AVIF",
	de_DE="Nach AVIF konvertiert",
	nl_NL="Geconverteerd naar AVIF",
	ru_RU="Преобразовано в AVIF",
	zh_CN="已转换为 AVIF",
	ja="AVIF に変換済み",
)
add(
	"AVIF failed, used WebP",
	es_ES="AVIF falló, se usó WebP",
	fr_FR="AVIF échoué, WebP utilisé",
	de_DE="AVIF fehlgeschlagen, WebP verwendet",
	nl_NL="AVIF mislukt, WebP gebruikt",
	ru_RU="AVIF не удался, использован WebP",
	zh_CN="AVIF 失败，已改用 WebP",
	ja="AVIF 失敗、WebP を使用",
)
add(
	"Converted to WebP",
	es_ES="Convertido a WebP",
	fr_FR="Converti en WebP",
	de_DE="Nach WebP konvertiert",
	nl_NL="Geconverteerd naar WebP",
	ru_RU="Преобразовано в WebP",
	zh_CN="已转换为 WebP",
	ja="WebP に変換済み",
)
add(
	"Conversion failed",
	es_ES="Conversión fallida",
	fr_FR="Conversion échouée",
	de_DE="Konvertierung fehlgeschlagen",
	nl_NL="Conversie mislukt",
	ru_RU="Преобразование не удалось",
	zh_CN="转换失败",
	ja="変換に失敗",
)
add(
	"JPEG companion created",
	es_ES="Compañero JPEG creado",
	fr_FR="Compagnon JPEG créé",
	de_DE="JPEG-Begleiter erstellt",
	nl_NL="JPEG-companion gemaakt",
	ru_RU="JPEG-компаньон создан",
	zh_CN="已创建 JPEG 配套",
	ja="JPEG コンパニオンを作成",
)
add(
	"Dismiss button (accessibility)",
	es_ES="Botón descartar (accesibilidad)",
	fr_FR="Bouton fermer (accessibilité)",
	de_DE="Schließen-Schaltfläche (Barrierefreiheit)",
	nl_NL="Sluitknop (toegankelijkheid)",
	ru_RU="Кнопка закрытия (доступность)",
	zh_CN="关闭按钮（无访问性）",
	ja="閉じるボタン（アクセシビリティ）",
)
add(
	"Converter quality (1-100)",
	es_ES="Calidad del convertidor (1-100)",
	fr_FR="Qualité du convertisseur (1-100)",
	de_DE="Konverterqualität (1–100)",
	nl_NL="Converterkwaliteit (1-100)",
	ru_RU="Качество конвертера (1–100)",
	zh_CN="转换器质量（1-100）",
	ja="コンバーター品質（1〜100）",
)
add(
	"Used by Tools > Menagerie > Image Converter when encoding to AVIF, WebP, JPEG, or PNG.",
	es_ES="Lo usa Herramientas > Menagerie > Convertidor de imágenes al codificar a AVIF, WebP, JPEG o PNG.",
	fr_FR="Utilisé par Outils > Menagerie > Convertisseur d’images lors de l’encodage en AVIF, WebP, JPEG ou PNG.",
	de_DE="Wird von Werkzeuge > Menagerie > Bildkonverter beim Kodieren nach AVIF, WebP, JPEG oder PNG verwendet.",
	nl_NL="Gebruikt door Gereedschap > Menagerie > Afbeeldingsconverter bij coderen naar AVIF, WebP, JPEG of PNG.",
	ru_RU="Используется в Инструменты > Menagerie > Конвертер изображений при кодировании в AVIF, WebP, JPEG или PNG.",
	zh_CN="由 工具 > Menagerie > 图片转换器 在编码为 AVIF、WebP、JPEG 或 PNG 时使用。",
	ja="ツール > Menagerie > 画像コンバーター が AVIF、WebP、JPEG、PNG へエンコードするときに使用します。",
)
add(
	"Convert when useful",
	es_ES="Convertir cuando sea útil",
	fr_FR="Convertir si utile",
	de_DE="Nur konvertieren, wenn sinnvoll",
	nl_NL="Converteren wanneer nuttig",
	ru_RU="Преобразовывать, когда полезно",
	zh_CN="有益时才转换",
	ja="有用な場合に変換",
)
add(
	"Skip re-encoding in the Image Converter when the new file would not be smaller.",
	es_ES="Omite la recodificación en el Convertidor de imágenes cuando el archivo nuevo no sería más pequeño.",
	fr_FR="Ignore le réencodage dans le Convertisseur d’images lorsque le nouveau fichier ne serait pas plus petit.",
	de_DE="Überspringt das erneute Kodieren im Bildkonverter, wenn die neue Datei nicht kleiner wäre.",
	nl_NL="Sla hercodering in de Afbeeldingsconverter over als het nieuwe bestand niet kleiner zou zijn.",
	ru_RU="Пропускает перекодирование в Конвертере изображений, если новый файл не будет меньше.",
	zh_CN="如果新文件不会更小，则在图片转换器中跳过重新编码。",
	ja="新しいファイルが小さくならない場合、画像コンバーターでの再エンコードをスキップします。",
)
add(
	"Save Changes",
	es_ES="Guardar cambios",
	fr_FR="Enregistrer les modifications",
	de_DE="Änderungen speichern",
	nl_NL="Wijzigingen opslaan",
	ru_RU="Сохранить изменения",
	zh_CN="保存更改",
	ja="変更を保存",
)
add(
	"Starting…",
	es_ES="Iniciando…",
	fr_FR="Démarrage…",
	de_DE="Startet…",
	nl_NL="Bezig met starten…",
	ru_RU="Запуск…",
	zh_CN="正在开始…",
	ja="開始しています…",
)
add(
	"Converting…",
	es_ES="Convirtiendo…",
	fr_FR="Conversion…",
	de_DE="Konvertiert…",
	nl_NL="Bezig met converteren…",
	ru_RU="Преобразование…",
	zh_CN="正在转换…",
	ja="変換中…",
)
add(
	"Conversion finished.",
	es_ES="Conversión finalizada.",
	fr_FR="Conversion terminée.",
	de_DE="Konvertierung abgeschlossen.",
	nl_NL="Conversie voltooid.",
	ru_RU="Преобразование завершено.",
	zh_CN="转换完成。",
	ja="変換が完了しました。",
)
add(
	"Converting %1$s of %2$s…",
	es_ES="Convirtiendo %1$s de %2$s…",
	fr_FR="Conversion de %1$s sur %2$s…",
	de_DE="Konvertiere %1$s von %2$s…",
	nl_NL="%1$s van %2$s converteren…",
	ru_RU="Преобразование %1$s из %2$s…",
	zh_CN="正在转换第 %1$s 张，共 %2$s 张…",
	ja="%2$s 件中 %1$s 件を変換中…",
)
add(
	"Convert all Media Library images to the selected format? This cannot be undone.",
	es_ES="¿Convertir todas las imágenes de la biblioteca de medios al formato seleccionado? Esto no se puede deshacer.",
	fr_FR="Convertir toutes les images de la médiathèque vers le format sélectionné ? Cette action est irréversible.",
	de_DE="Alle Mediathek-Bilder in das ausgewählte Format konvertieren? Dies kann nicht rückgängig gemacht werden.",
	nl_NL="Alle mediabibliotheek-afbeeldingen converteren naar het geselecteerde formaat? Dit kan niet ongedaan worden gemaakt.",
	ru_RU="Преобразовать все изображения медиатеки в выбранный формат? Это действие нельзя отменить.",
	zh_CN="要将媒体库中的所有图片转换为所选格式吗？此操作无法撤销。",
	ja="メディアライブラリのすべての画像を選択した形式に変換しますか？この操作は元に戻せません。",
)
add(
	"No images found in the Media Library.",
	es_ES="No se encontraron imágenes en la biblioteca de medios.",
	fr_FR="Aucune image trouvée dans la médiathèque.",
	de_DE="Keine Bilder in der Mediathek gefunden.",
	nl_NL="Geen afbeeldingen gevonden in de mediabibliotheek.",
	ru_RU="В медиатеке не найдено изображений.",
	zh_CN="媒体库中未找到图片。",
	ja="メディアライブラリに画像が見つかりません。",
)
add(
	"Converted: %d",
	es_ES="Convertidos: %d",
	fr_FR="Convertis : %d",
	de_DE="Konvertiert: %d",
	nl_NL="Geconverteerd: %d",
	ru_RU="Преобразовано: %d",
	zh_CN="已转换：%d",
	ja="変換済み: %d",
)
add(
	"Skipped: %d",
	es_ES="Omitidos: %d",
	fr_FR="Ignorés : %d",
	de_DE="Übersprungen: %d",
	nl_NL="Overgeslagen: %d",
	ru_RU="Пропущено: %d",
	zh_CN="已跳过：%d",
	ja="スキップ: %d",
)
add(
	"Failed: %d",
	es_ES="Fallidos: %d",
	fr_FR="Échoués : %d",
	de_DE="Fehlgeschlagen: %d",
	nl_NL="Mislukt: %d",
	ru_RU="Ошибок: %d",
	zh_CN="失败：%d",
	ja="失敗: %d",
)
add(
	"Failed conversions",
	es_ES="Conversiones fallidas",
	fr_FR="Conversions échouées",
	de_DE="Fehlgeschlagene Konvertierungen",
	nl_NL="Mislukte conversies",
	ru_RU="Неудачные преобразования",
	zh_CN="转换失败",
	ja="失敗した変換",
)
add(
	"…and %d more.",
	es_ES="…y %d más.",
	fr_FR="…et %d de plus.",
	de_DE="…und %d weitere.",
	nl_NL="…en nog %d.",
	ru_RU="…и ещё %d.",
	zh_CN="…还有 %d 个。",
	ja="…他 %d 件。",
)
add(
	"You are not allowed to convert images.",
	es_ES="No tienes permiso para convertir imágenes.",
	fr_FR="Vous n’êtes pas autorisé à convertir des images.",
	de_DE="Sie dürfen keine Bilder konvertieren.",
	nl_NL="Je mag geen afbeeldingen converteren.",
	ru_RU="Вам не разрешено преобразовывать изображения.",
	zh_CN="你无权转换图片。",
	ja="画像を変換する権限がありません。",
)
add(
	"Security check failed. Reload the page and try again.",
	es_ES="La comprobación de seguridad falló. Recarga la página e inténtalo de nuevo.",
	fr_FR="Échec du contrôle de sécurité. Rechargez la page et réessayez.",
	de_DE="Sicherheitsprüfung fehlgeschlagen. Laden Sie die Seite neu und versuchen Sie es erneut.",
	nl_NL="Beveiligingscontrole mislukt. Laad de pagina opnieuw en probeer het opnieuw.",
	ru_RU="Проверка безопасности не пройдена. Обновите страницу и попробуйте снова.",
	zh_CN="安全检查失败。请重新加载页面后再试。",
	ja="セキュリティチェックに失敗しました。ページを再読み込みして再試行してください。",
)
add(
	"Already in the target format.",
	es_ES="Ya está en el formato de destino.",
	fr_FR="Déjà au format cible.",
	de_DE="Bereits im Zielformat.",
	nl_NL="Al in het doelformaat.",
	ru_RU="Уже в целевом формате.",
	zh_CN="已是目标格式。",
	ja="すでに変換先形式です。",
)
add(
	"Converted",
	es_ES="Convertidos",
	fr_FR="Convertis",
	de_DE="Konvertiert",
	nl_NL="Geconverteerd",
	ru_RU="Преобразовано",
	zh_CN="已转换",
	ja="変換済み",
)
add(
	"Skipped",
	es_ES="Omitidos",
	fr_FR="Ignorés",
	de_DE="Übersprungen",
	nl_NL="Overgeslagen",
	ru_RU="Пропущено",
	zh_CN="已跳过",
	ja="スキップ",
)
add(
	"Failed",
	es_ES="Fallidos",
	fr_FR="Échoués",
	de_DE="Fehlgeschlagen",
	nl_NL="Mislukt",
	ru_RU="Ошибки",
	zh_CN="失败",
	ja="失敗",
)
add(
	"Something went wrong. Please try again.",
	es_ES="Algo salió mal. Inténtalo de nuevo.",
	fr_FR="Une erreur s’est produite. Veuillez réessayer.",
	de_DE="Etwas ist schiefgelaufen. Bitte erneut versuchen.",
	nl_NL="Er is iets misgegaan. Probeer het opnieuw.",
	ru_RU="Что-то пошло не так. Попробуйте ещё раз.",
	zh_CN="出了点问题。请重试。",
	ja="問題が発生しました。もう一度お試しください。",
)
add(
	"Image converted to AVIF successfully and uploaded.",
	es_ES="Imagen convertida a AVIF correctamente y subida.",
	fr_FR="Image convertie en AVIF avec succès et envoyée.",
	de_DE="Bild erfolgreich nach AVIF konvertiert und hochgeladen.",
	nl_NL="Afbeelding succesvol naar AVIF geconverteerd en geüpload.",
	ru_RU="Изображение успешно преобразовано в AVIF и загружено.",
	zh_CN="图片已成功转换为 AVIF 并上传。",
	ja="画像を AVIF に変換してアップロードしました。",
)
add(
	"Image couldn't be converted to AVIF; converted to WebP instead and uploaded.",
	es_ES="No se pudo convertir la imagen a AVIF; se convirtió a WebP y se subió.",
	fr_FR="Impossible de convertir l’image en AVIF ; convertie en WebP à la place et envoyée.",
	de_DE="Bild konnte nicht nach AVIF konvertiert werden; stattdessen nach WebP konvertiert und hochgeladen.",
	nl_NL="Afbeelding kon niet naar AVIF worden geconverteerd; in plaats daarvan naar WebP geconverteerd en geüpload.",
	ru_RU="Не удалось преобразовать изображение в AVIF; вместо этого преобразовано в WebP и загружено.",
	zh_CN="无法将图片转换为 AVIF；已改为转换为 WebP 并上传。",
	ja="画像を AVIF に変換できませんでした。代わりに WebP に変換してアップロードしました。",
)
add(
	"Image converted to WebP successfully and uploaded.",
	es_ES="Imagen convertida a WebP correctamente y subida.",
	fr_FR="Image convertie en WebP avec succès et envoyée.",
	de_DE="Bild erfolgreich nach WebP konvertiert und hochgeladen.",
	nl_NL="Afbeelding succesvol naar WebP geconverteerd en geüpload.",
	ru_RU="Изображение успешно преобразовано в WebP и загружено.",
	zh_CN="图片已成功转换为 WebP 并上传。",
	ja="画像を WebP に変換してアップロードしました。",
)
add(
	"Image couldn't be converted to the selected format; original uploaded.",
	es_ES="No se pudo convertir la imagen al formato seleccionado; se subió el original.",
	fr_FR="Impossible de convertir l’image au format sélectionné ; original envoyé.",
	de_DE="Bild konnte nicht in das gewählte Format konvertiert werden; Original hochgeladen.",
	nl_NL="Afbeelding kon niet naar het geselecteerde formaat worden geconverteerd; origineel geüpload.",
	ru_RU="Не удалось преобразовать изображение в выбранный формат; загружен оригинал.",
	zh_CN="无法将图片转换为所选格式；已上传原图。",
	ja="選択した形式へ変換できませんでした。元のファイルをアップロードしました。",
)
add(
	"JPEG fallback companion created.",
	es_ES="Compañero JPEG de respaldo creado.",
	fr_FR="Compagnon JPEG de repli créé.",
	de_DE="JPEG-Fallback-Begleiter erstellt.",
	nl_NL="JPEG-fallback-companion gemaakt.",
	ru_RU="Создан запасной JPEG-компаньон.",
	zh_CN="已创建 JPEG 回退配套。",
	ja="JPEG フォールバックコンパニオンを作成しました。",
)
add(
	"Dismiss notification",
	es_ES="Descartar notificación",
	fr_FR="Fermer la notification",
	de_DE="Benachrichtigung schließen",
	nl_NL="Melding sluiten",
	ru_RU="Закрыть уведомление",
	zh_CN="关闭通知",
	ja="通知を閉じる",
)
add(
	"Invalid attachment.",
	es_ES="Adjunto no válido.",
	fr_FR="Média non valide.",
	de_DE="Ungültiger Anhang.",
	nl_NL="Ongeldige bijlage.",
	ru_RU="Недопустимое вложение.",
	zh_CN="无效的附件。",
	ja="無効な添付ファイルです。",
)
add(
	"You cannot edit this attachment.",
	es_ES="No puedes editar este adjunto.",
	fr_FR="Vous ne pouvez pas modifier ce média.",
	de_DE="Sie können diesen Anhang nicht bearbeiten.",
	nl_NL="Je kunt deze bijlage niet bewerken.",
	ru_RU="Вы не можете изменить это вложение.",
	zh_CN="你无法编辑此附件。",
	ja="この添付ファイルを編集する権限がありません。",
)
add(
	"You cannot upload files.",
	es_ES="No puedes subir archivos.",
	fr_FR="Vous ne pouvez pas envoyer de fichiers.",
	de_DE="Sie können keine Dateien hochladen.",
	nl_NL="Je kunt geen bestanden uploaden.",
	ru_RU="Вы не можете загружать файлы.",
	zh_CN="你无法上传文件。",
	ja="ファイルをアップロードする権限がありません。",
)
add(
	"Not an image.",
	es_ES="No es una imagen.",
	fr_FR="Ce n’est pas une image.",
	de_DE="Kein Bild.",
	nl_NL="Geen afbeelding.",
	ru_RU="Это не изображение.",
	zh_CN="不是图片。",
	ja="画像ではありません。",
)
add(
	"GIF and SVG files are left unchanged.",
	es_ES="Los archivos GIF y SVG se dejan sin cambios.",
	fr_FR="Les fichiers GIF et SVG sont laissés inchangés.",
	de_DE="GIF- und SVG-Dateien bleiben unverändert.",
	nl_NL="GIF- en SVG-bestanden blijven ongewijzigd.",
	ru_RU="Файлы GIF и SVG не изменяются.",
	zh_CN="GIF 和 SVG 文件保持不变。",
	ja="GIF と SVG ファイルはそのまま残します。",
)
add(
	"File is missing or unreadable.",
	es_ES="El archivo falta o no se puede leer.",
	fr_FR="Le fichier est manquant ou illisible.",
	de_DE="Datei fehlt oder ist nicht lesbar.",
	nl_NL="Bestand ontbreekt of is onleesbaar.",
	ru_RU="Файл отсутствует или не читается.",
	zh_CN="文件缺失或不可读。",
	ja="ファイルが見つからないか、読み取れません。",
)
add(
	"Could not read file size.",
	es_ES="No se pudo leer el tamaño del archivo.",
	fr_FR="Impossible de lire la taille du fichier.",
	de_DE="Dateigröße konnte nicht gelesen werden.",
	nl_NL="Kon de bestandsgrootte niet lezen.",
	ru_RU="Не удалось прочитать размер файла.",
	zh_CN="无法读取文件大小。",
	ja="ファイルサイズを読み取れませんでした。",
)
add(
	"Encoding failed (format may be unsupported on this host).",
	es_ES="La codificación falló (el formato puede no ser compatible en este servidor).",
	fr_FR="Échec de l’encodage (le format peut être non pris en charge sur cet hébergeur).",
	de_DE="Kodierung fehlgeschlagen (Format auf diesem Host möglicherweise nicht unterstützt).",
	nl_NL="Coderen mislukt (formaat wordt mogelijk niet ondersteund op deze host).",
	ru_RU="Ошибка кодирования (формат может не поддерживаться на этом хосте).",
	zh_CN="编码失败（此主机可能不支持该格式）。",
	ja="エンコードに失敗しました（このホストでは形式が非対応の可能性があります）。",
)
add(
	"Already small enough; left unchanged.",
	es_ES="Ya es suficientemente pequeño; se dejó sin cambios.",
	fr_FR="Déjà assez petit ; laissé inchangé.",
	de_DE="Bereits klein genug; unverändert gelassen.",
	nl_NL="Al klein genoeg; ongewijzigd gelaten.",
	ru_RU="Уже достаточно мало; без изменений.",
	zh_CN="已经足够小；未作更改。",
	ja="十分に小さいため、変更しませんでした。",
)
add(
	"Could not regenerate image sizes.",
	es_ES="No se pudieron regenerar los tamaños de imagen.",
	fr_FR="Impossible de régénérer les tailles d’image.",
	de_DE="Bildgrößen konnten nicht neu erzeugt werden.",
	nl_NL="Kon afbeeldingsformaten niet opnieuw genereren.",
	ru_RU="Не удалось пересоздать размеры изображения.",
	zh_CN="无法重新生成图片尺寸。",
	ja="画像サイズを再生成できませんでした。",
)


def parse_pot(path: Path) -> list[tuple[str, str, list[str]]]:
	"""Return list of (msgid, flags, comments)."""
	text = path.read_text(encoding="utf-8")
	blocks = re.split(r"\n\n+", text)
	out: list[tuple[str, str, list[str]]] = []
	for block in blocks:
		if "msgid " not in block:
			continue
		comments = []
		flags = ""
		msgid_parts: list[str] = []
		mode = None
		for line in block.splitlines():
			if line.startswith("#,"):
				flags = line[2:].strip()
			elif line.startswith("#"):
				comments.append(line)
			elif line.startswith("msgid "):
				mode = "id"
				msgid_parts = [line[6:]]
			elif line.startswith("msgstr"):
				mode = "str"
			elif mode == "id" and line.startswith('"'):
				msgid_parts.append(line)
		if not msgid_parts:
			continue
		raw = "".join(
			p[1:-1] if p.startswith('"') and p.endswith('"') else p for p in msgid_parts
		)
		msgid = (
			raw.replace("\\\\", "\x00")
			.replace("\\n", "\n")
			.replace("\\t", "\t")
			.replace('\\"', '"')
			.replace("\x00", "\\")
		)
		if msgid == "":
			continue
		out.append((msgid, flags, comments))
	return out


def po_escape(s: str) -> str:
	return (
		s.replace("\\", "\\\\")
		.replace('"', '\\"')
		.replace("\n", "\\n")
		.replace("\t", "\\t")
	)


def format_msgid(msgid: str) -> str:
	if "\n" in msgid:
		lines = msgid.split("\n")
		parts = ['msgid ""']
		for i, line in enumerate(lines):
			suffix = "\\n" if i < len(lines) - 1 else ""
			parts.append(f'"{po_escape(line)}{suffix}"')
		return "\n".join(parts)
	if len(msgid) > 70:
		# wrap roughly like xgettext for long singles — keep one line for simplicity
		return f'msgid "{po_escape(msgid)}"'
	return f'msgid "{po_escape(msgid)}"'


def format_msgstr(msgstr: str) -> str:
	if "\n" in msgstr:
		lines = msgstr.split("\n")
		parts = ['msgstr ""']
		for i, line in enumerate(lines):
			suffix = "\\n" if i < len(lines) - 1 else ""
			parts.append(f'"{po_escape(line)}{suffix}"')
		return "\n".join(parts)
	return f'msgstr "{po_escape(msgstr)}"'


add(
	'WordPress 7.1+ handles upload encoding. Menagerie can skip unused thumbnails, generate sizes when they are requested, and keep JPEG companions for older browsers and social previews.',
	es_ES='WordPress 7.1+ gestiona la codificación de subidas. Menagerie puede omitir miniaturas no usadas, generar tamaños cuando se solicitan y conservar compañeros JPEG para navegadores antiguos y vistas previas sociales.',
	fr_FR='WordPress 7.1+ gère l’encodage des téléversements. Menagerie peut ignorer les miniatures inutiles, générer les tailles à la demande et conserver des compagnons JPEG pour les anciens navigateurs et les aperçus sociaux.',
	de_DE='WordPress 7.1+ übernimmt die Upload-Kodierung. Menagerie kann ungenutzte Vorschaubilder überspringen, Größen bei Bedarf erzeugen und JPEG-Begleiter für ältere Browser und soziale Vorschauen behalten.',
	nl_NL='WordPress 7.1+ verzorgt de uploadcodering. Menagerie kan ongebruikte miniaturen overslaan, formaten genereren wanneer ze worden gevraagd en JPEG-companions bewaren voor oudere browsers en sociale voorbeelden.',
	ru_RU='WordPress 7.1+ кодирует загрузки. Menagerie может не создавать неиспользуемые миниатюры, генерировать размеры по запросу и сохранять JPEG-компаньоны для старых браузеров и превью.',
	zh_CN='WordPress 7.1+ 负责上传编码。Menagerie 可以跳过未使用的缩略图，在请求时生成尺寸，并为旧浏览器和社交预览保留 JPEG 配套图。',
	ja='WordPress 7.1+ がアップロードのエンコードを担当します。Menagerie は未使用のサムネイル生成を省略し、要求時にサイズを生成し、古いブラウザとソーシャルプレビュー用の JPEG コンパニオンを保持できます。',
)

add(
	'Image generation',
	es_ES='Generación de imágenes',
	fr_FR='Génération d’images',
	de_DE='Bilderzeugung',
	nl_NL='Afbeeldingen genereren',
	ru_RU='Генерация изображений',
	zh_CN='图像生成',
	ja='画像生成',
)

add(
	'On-demand image generation',
	es_ES='Generación de imágenes bajo demanda',
	fr_FR='Génération d’images à la demande',
	de_DE='Bilderzeugung bei Bedarf',
	nl_NL='Afbeeldingen op aanvraag genereren',
	ru_RU='Генерация изображений по запросу',
	zh_CN='按需生成图像',
	ja='オンデマンド画像生成',
)

add(
	'Create resized copies only when a page or browser asks for them, then reuse the cached copy.',
	es_ES='Crea copias redimensionadas solo cuando una página o un navegador las pide, y luego reutiliza la copia en caché.',
	fr_FR='Crée des copies redimensionnées seulement lorsqu’une page ou un navigateur les demande, puis réutilise la copie en cache.',
	de_DE='Erzeugt verkleinerte Kopien nur, wenn eine Seite oder ein Browser sie anfordert, und verwendet die zwischengespeicherte Kopie erneut.',
	nl_NL='Maakt verkleinde kopieën alleen wanneer een pagina of browser erom vraagt, en hergebruikt daarna de cachekopie.',
	ru_RU='Создаёт уменьшенные копии только когда страница или браузер их запрашивает, затем повторно использует кэш.',
	zh_CN='仅在页面或浏览器请求时创建缩放副本，然后复用缓存副本。',
	ja='ページやブラウザが要求したときだけリサイズしたコピーを作成し、キャッシュしたコピーを再利用します。',
)

add(
	'Skip automatic WordPress thumbnails',
	es_ES='Omitir miniaturas automáticas de WordPress',
	fr_FR='Ignorer les miniatures automatiques de WordPress',
	de_DE='Automatische WordPress-Vorschaubilder überspringen',
	nl_NL='Automatische WordPress-miniaturen overslaan',
	ru_RU='Пропускать автоматические миниатюры WordPress',
	zh_CN='跳过 WordPress 自动缩略图',
	ja='WordPress の自動サムネイルを省略',
)

add(
	'On new uploads, keep the original and do not pre-generate thumbnail, medium, large, or theme sizes. Existing thumbnail files are left in place. Requires on-demand generation.',
	es_ES='En subidas nuevas, conserva el original y no genera de antemano thumbnail, medium, large ni tamaños del tema. Los archivos de miniaturas existentes se dejan. Requiere generación bajo demanda.',
	fr_FR='Pour les nouveaux téléversements, conserve l’original et ne pré-génère pas thumbnail, medium, large ni les tailles du thème. Les miniatures existantes restent. Nécessite la génération à la demande.',
	de_DE='Bei neuen Uploads das Original behalten und thumbnail, medium, large oder Theme-Größen nicht vorab erzeugen. Vorhandene Vorschaudateien bleiben. Erfordert Erzeugung bei Bedarf.',
	nl_NL='Bewaar bij nieuwe uploads het origineel en genereer thumbnail, medium, large of themaformaten niet vooraf. Bestaande miniatuurbestanden blijven staan. Vereist generatie op aanvraag.',
	ru_RU='При новых загрузках сохраняет оригинал и не создаёт заранее thumbnail, medium, large и размеры темы. Существующие миниатюры остаются. Нужна генерация по запросу.',
	zh_CN='新上传时保留原图，不预先生成 thumbnail、medium、large 或主题尺寸。已有缩略图文件保持不变。需要开启按需生成。',
	ja='新規アップロードでは原本を残し、thumbnail、medium、large、テーマサイズを事前生成しません。既存のサムネイルファイルはそのままです。オンデマンド生成が必要です。',
)

add(
	'Responsive image delivery',
	es_ES='Entrega de imágenes adaptable',
	fr_FR='Diffusion d’images responsive',
	de_DE='Responsive Bildauslieferung',
	nl_NL='Responsieve afbeeldingslevering',
	ru_RU='Адаптивная выдача изображений',
	zh_CN='响应式图像交付',
	ja='レスポンシブ画像配信',
)

add(
	'Add srcset candidates so browsers can download a size that matches the layout and screen density.',
	es_ES='Añade candidatos srcset para que el navegador descargue un tamaño acorde al diseño y a la densidad de pantalla.',
	fr_FR='Ajoute des candidats srcset pour que le navigateur télécharge une taille adaptée à la mise en page et à la densité d’écran.',
	de_DE='Fügt srcset-Kandidaten hinzu, damit Browser eine Größe passend zu Layout und Bildschirmdichte laden.',
	nl_NL='Voegt srcset-kandidaten toe zodat browsers een formaat kunnen downloaden dat past bij de layout en schermdichtheid.',
	ru_RU='Добавляет варианты srcset, чтобы браузер скачивал размер, подходящий макету и плотности экрана.',
	zh_CN='添加 srcset 候选，让浏览器下载与布局和屏幕密度匹配的尺寸。',
	ja='レイアウトと画面密度に合うサイズをブラウザが取得できるよう srcset 候補を追加します。',
)

add(
	'Deliver WebP',
	es_ES='Entregar WebP',
	fr_FR='Diffuser en WebP',
	de_DE='WebP ausliefern',
	nl_NL='WebP leveren',
	ru_RU='Отдавать WebP',
	zh_CN='交付 WebP',
	ja='WebP を配信',
)

add(
	'When the server can encode WebP, offer WebP derivatives to browsers that support it.',
	es_ES='Si el servidor puede codificar WebP, ofrece derivados WebP a los navegadores que lo admiten.',
	fr_FR='Si le serveur peut encoder le WebP, propose des dérivés WebP aux navigateurs qui le prennent en charge.',
	de_DE='Wenn der Server WebP kodieren kann, WebP-Ableitungen für unterstützende Browser anbieten.',
	nl_NL='Als de server WebP kan encoderen, WebP-afgeleiden aanbieden aan browsers die dat ondersteunen.',
	ru_RU='Если сервер умеет кодировать WebP, предлагать WebP-производные браузерам с поддержкой.',
	zh_CN='当服务器可以编码 WebP 时，向支持的浏览器提供 WebP 衍生图。',
	ja='サーバーが WebP をエンコードできる場合、対応ブラウザに WebP 派生画像を提供します。',
)

add(
	'Deliver AVIF',
	es_ES='Entregar AVIF',
	fr_FR='Diffuser en AVIF',
	de_DE='AVIF ausliefern',
	nl_NL='AVIF leveren',
	ru_RU='Отдавать AVIF',
	zh_CN='交付 AVIF',
	ja='AVIF を配信',
)

add(
	'When the server can encode AVIF, offer AVIF derivatives to browsers that support it.',
	es_ES='Si el servidor puede codificar AVIF, ofrece derivados AVIF a los navegadores que lo admiten.',
	fr_FR='Si le serveur peut encoder l’AVIF, propose des dérivés AVIF aux navigateurs qui le prennent en charge.',
	de_DE='Wenn der Server AVIF kodieren kann, AVIF-Ableitungen für unterstützende Browser anbieten.',
	nl_NL='Als de server AVIF kan encoderen, AVIF-afgeleiden aanbieden aan browsers die dat ondersteunen.',
	ru_RU='Если сервер умеет кодировать AVIF, предлагать AVIF-производные браузерам с поддержкой.',
	zh_CN='当服务器可以编码 AVIF 时，向支持的浏览器提供 AVIF 衍生图。',
	ja='サーバーが AVIF をエンコードできる場合、対応ブラウザに AVIF 派生画像を提供します。',
)

add(
	'Image exclusions',
	es_ES='Exclusiones de imágenes',
	fr_FR='Exclusions d’images',
	de_DE='Bildausschlüsse',
	nl_NL='Afbeeldingsuitsluitingen',
	ru_RU='Исключения изображений',
	zh_CN='图像排除',
	ja='画像の除外',
)

add(
	'One URL fragment per line. Matching images are left unchanged. You can also add the class menagerie-skip to an image.',
	es_ES='Un fragmento de URL por línea. Las imágenes coincidentes no se modifican. También puedes añadir la clase menagerie-skip a una imagen.',
	fr_FR='Un fragment d’URL par ligne. Les images correspondantes restent inchangées. Vous pouvez aussi ajouter la classe menagerie-skip à une image.',
	de_DE='Ein URL-Fragment pro Zeile. Passende Bilder bleiben unverändert. Du kannst einem Bild auch die Klasse menagerie-skip geben.',
	nl_NL='Eén URL-fragment per regel. Overeenkomende afbeeldingen blijven ongewijzigd. Je kunt ook de class menagerie-skip aan een afbeelding toevoegen.',
	ru_RU='Один фрагмент URL на строку. Совпавшие изображения не меняются. Также можно добавить класс menagerie-skip.',
	zh_CN='每行一个 URL 片段。匹配的图像保持不变。也可以给图像添加 menagerie-skip 类。',
	ja='1 行に 1 つの URL 断片。一致した画像は変更しません。画像に menagerie-skip クラスを付けることもできます。',
)

add(
	'Cache management',
	es_ES='Gestión de caché',
	fr_FR='Gestion du cache',
	de_DE='Cache-Verwaltung',
	nl_NL='Cachebeheer',
	ru_RU='Управление кэшем',
	zh_CN='缓存管理',
	ja='キャッシュ管理',
)

add(
	'Maximum cache size (MB)',
	es_ES='Tamaño máximo de caché (MB)',
	fr_FR='Taille maximale du cache (Mo)',
	de_DE='Maximale Cachegröße (MB)',
	nl_NL='Maximale cachegrootte (MB)',
	ru_RU='Максимальный размер кэша (МБ)',
	zh_CN='最大缓存大小（MB）',
	ja='キャッシュの最大サイズ（MB）',
)

add(
	'Default 2048 (2 GB). Only generated copies count. Original uploads are never included.',
	es_ES='Predeterminado 2048 (2 GB). Solo cuentan las copias generadas. Las subidas originales nunca se incluyen.',
	fr_FR='Par défaut 2048 (2 Go). Seules les copies générées comptent. Les originaux ne sont jamais inclus.',
	de_DE='Standard 2048 (2 GB). Es zählen nur erzeugte Kopien. Originale Uploads sind nie enthalten.',
	nl_NL='Standaard 2048 (2 GB). Alleen gegenereerde kopieën tellen mee. Originele uploads worden nooit meegerekend.',
	ru_RU='По умолчанию 2048 (2 ГБ). Учитываются только созданные копии. Оригиналы не входят.',
	zh_CN='默认 2048（2 GB）。只统计生成的副本，从不包含原始上传。',
	ja='既定値は 2048（2 GB）です。生成コピーだけを数え、元のアップロードは含めません。',
)

add(
	'Remove unused copies after (days)',
	es_ES='Eliminar copias no usadas después de (días)',
	fr_FR='Supprimer les copies inutilisées après (jours)',
	de_DE='Ungenutzte Kopien entfernen nach (Tagen)',
	nl_NL='Ongebruikte kopieën verwijderen na (dagen)',
	ru_RU='Удалять неиспользуемые копии через (дней)',
	zh_CN='多少天后删除未使用的副本',
	ja='未使用コピーを削除するまでの日数',
)

add(
	'Default 30. A copy is unused when it has not been requested for this many days.',
	es_ES='Predeterminado 30. Una copia no se usa si no se ha pedido durante estos días.',
	fr_FR='Par défaut 30. Une copie est inutilisée si elle n’a pas été demandée pendant ce nombre de jours.',
	de_DE='Standard 30. Eine Kopie gilt als ungenutzt, wenn sie so viele Tage nicht angefordert wurde.',
	nl_NL='Standaard 30. Een kopie is ongebruikt als die zoveel dagen niet is opgevraagd.',
	ru_RU='По умолчанию 30. Копия считается неиспользуемой, если её не запрашивали столько дней.',
	zh_CN='默认 30。如果这么多天没有被请求，该副本即视为未使用。',
	ja='既定値は 30 です。この日数のあいだ要求されなければ未使用とみなします。',
)

add(
	'Cleanup frequency',
	es_ES='Frecuencia de limpieza',
	fr_FR='Fréquence de nettoyage',
	de_DE='Bereinigungsintervall',
	nl_NL='Opschoonfrequentie',
	ru_RU='Частота очистки',
	zh_CN='清理频率',
	ja='クリーンアップ頻度',
)

add(
	'Daily',
	es_ES='Diaria',
	fr_FR='Quotidienne',
	de_DE='Täglich',
	nl_NL='Dagelijks',
	ru_RU='Ежедневно',
	zh_CN='每天',
	ja='毎日',
)

add(
	'Twice daily',
	es_ES='Dos veces al día',
	fr_FR='Deux fois par jour',
	de_DE='Zweimal täglich',
	nl_NL='Twee keer per dag',
	ru_RU='Дважды в день',
	zh_CN='每天两次',
	ja='1 日 2 回',
)

add(
	'Weekly',
	es_ES='Semanal',
	fr_FR='Hebdomadaire',
	de_DE='Wöchentlich',
	nl_NL='Wekelijks',
	ru_RU='Еженедельно',
	zh_CN='每周',
	ja='毎週',
)

add(
	'Cleanup runs in small batches and catches up if a scheduled run was missed.',
	es_ES='La limpieza se ejecuta en lotes pequeños y se pone al día si se omitió una ejecución programada.',
	fr_FR='Le nettoyage s’exécute par petits lots et rattrape une exécution planifiée manquée.',
	de_DE='Die Bereinigung läuft in kleinen Stapeln und holt einen verpassten geplanten Lauf nach.',
	nl_NL='Opschonen gebeurt in kleine batches en haalt een gemiste geplande run in.',
	ru_RU='Очистка идёт небольшими пакетами и догоняет пропущенный запуск.',
	zh_CN='清理按小批量运行，如果错过计划任务会补跑。',
	ja='クリーンアップは小さな単位で実行され、予定された実行を逃した場合は後から追いつきます。',
)

add(
	'Minimum age before size eviction (days)',
	es_ES='Edad mínima antes de expulsar por tamaño (días)',
	fr_FR='Âge minimum avant éviction pour taille (jours)',
	de_DE='Mindestalter vor Größenverdrängung (Tage)',
	nl_NL='Minimumleeftijd voor verwijdering bij grootte (dagen)',
	ru_RU='Минимальный возраст перед вытеснением по размеру (дней)',
	zh_CN='因容量清理前的最短保留天数',
	ja='容量超過で削除するまでの最小日数',
)

add(
	'Default 7. When the cache is over the size limit, newer copies are kept when possible.',
	es_ES='Predeterminado 7. Si la caché supera el límite, se conservan las copias más nuevas cuando es posible.',
	fr_FR='Par défaut 7. Si le cache dépasse la limite, les copies plus récentes sont conservées si possible.',
	de_DE='Standard 7. Wenn der Cache das Limit überschreitet, bleiben neuere Kopien nach Möglichkeit erhalten.',
	nl_NL='Standaard 7. Als de cache de limiet overschrijdt, blijven nieuwere kopieën waar mogelijk behouden.',
	ru_RU='По умолчанию 7. Если кэш превышает лимит, более новые копии по возможности сохраняются.',
	zh_CN='默认 7。缓存超过大小限制时，会尽量保留较新的副本。',
	ja='既定値は 7 です。キャッシュが上限を超えた場合、可能な範囲で新しいコピーを残します。',
)

add(
	'Cleanup batch size',
	es_ES='Tamaño del lote de limpieza',
	fr_FR='Taille du lot de nettoyage',
	de_DE='Stapelgröße der Bereinigung',
	nl_NL='Batchgrootte voor opschonen',
	ru_RU='Размер пакета очистки',
	zh_CN='清理批量大小',
	ja='クリーンアップのバッチサイズ',
)

add(
	'Default 100 files per cleanup pass.',
	es_ES='Predeterminado 100 archivos por pasada de limpieza.',
	fr_FR='Par défaut 100 fichiers par passe de nettoyage.',
	de_DE='Standard 100 Dateien pro Bereinigungsdurchlauf.',
	nl_NL='Standaard 100 bestanden per opschoonronde.',
	ru_RU='По умолчанию 100 файлов за проход очистки.',
	zh_CN='默认每次清理 100 个文件。',
	ja='既定では 1 回のクリーンアップで 100 ファイルです。',
)

add(
	'Cache maintenance',
	es_ES='Mantenimiento de caché',
	fr_FR='Maintenance du cache',
	de_DE='Cache-Wartung',
	nl_NL='Cacheonderhoud',
	ru_RU='Обслуживание кэша',
	zh_CN='缓存维护',
	ja='キャッシュのメンテナンス',
)

add(
	'These actions only affect generated copies in the Menagerie cache. They never delete original uploads or Media Library files.',
	es_ES='Estas acciones solo afectan a las copias generadas en la caché de Menagerie. Nunca borran subidas originales ni archivos de la mediateca.',
	fr_FR='Ces actions ne concernent que les copies générées dans le cache Menagerie. Elles ne suppriment jamais les originaux ni les fichiers de la médiathèque.',
	de_DE='Diese Aktionen betreffen nur erzeugte Kopien im Menagerie-Cache. Originale Uploads und Mediathek-Dateien werden nie gelöscht.',
	nl_NL='Deze acties gelden alleen voor gegenereerde kopieën in de Menagerie-cache. Ze verwijderen nooit originele uploads of mediabibliotheekbestanden.',
	ru_RU='Эти действия затрагивают только созданные копии в кэше Menagerie. Оригиналы и файлы медиатеки не удаляются.',
	zh_CN='这些操作只影响 Menagerie 缓存中的生成副本，绝不会删除原始上传或媒体库文件。',
	ja='これらの操作は Menagerie キャッシュ内の生成コピーだけに作用します。元のアップロードやメディアライブラリのファイルは削除しません。',
)

add(
	'Current cache size',
	es_ES='Tamaño actual de la caché',
	fr_FR='Taille actuelle du cache',
	de_DE='Aktuelle Cachegröße',
	nl_NL='Huidige cachegrootte',
	ru_RU='Текущий размер кэша',
	zh_CN='当前缓存大小',
	ja='現在のキャッシュサイズ',
)

add(
	'Generated copies',
	es_ES='Copias generadas',
	fr_FR='Copies générées',
	de_DE='Erzeugte Kopien',
	nl_NL='Gegenereerde kopieën',
	ru_RU='Созданные копии',
	zh_CN='已生成副本',
	ja='生成済みコピー',
)

add(
	'Original images in cache',
	es_ES='Imágenes originales en caché',
	fr_FR='Images originales dans le cache',
	de_DE='Originalbilder im Cache',
	nl_NL='Originele afbeeldingen in cache',
	ru_RU='Оригинальные изображения в кэше',
	zh_CN='缓存中的原图',
	ja='キャッシュ内の元画像',
)

add(
	'Last cleanup',
	es_ES='Última limpieza',
	fr_FR='Dernier nettoyage',
	de_DE='Letzte Bereinigung',
	nl_NL='Laatste opschoning',
	ru_RU='Последняя очистка',
	zh_CN='上次清理',
	ja='前回のクリーンアップ',
)

add(
	'Never',
	es_ES='Nunca',
	fr_FR='Jamais',
	de_DE='Nie',
	nl_NL='Nooit',
	ru_RU='Никогда',
	zh_CN='从未',
	ja='未実施',
)

add(
	'Cleanup status',
	es_ES='Estado de la limpieza',
	fr_FR='État du nettoyage',
	de_DE='Bereinigungsstatus',
	nl_NL='Opschoonstatus',
	ru_RU='Статус очистки',
	zh_CN='清理状态',
	ja='クリーンアップ状態',
)

add(
	'Not run yet',
	es_ES='Aún no se ha ejecutado',
	fr_FR='Pas encore exécuté',
	de_DE='Noch nicht ausgeführt',
	nl_NL='Nog niet uitgevoerd',
	ru_RU='Ещё не запускалась',
	zh_CN='尚未运行',
	ja='まだ実行されていません',
)

add(
	'Run cache cleanup',
	es_ES='Ejecutar limpieza de caché',
	fr_FR='Lancer le nettoyage du cache',
	de_DE='Cache-Bereinigung ausführen',
	nl_NL='Cacheopschoning uitvoeren',
	ru_RU='Запустить очистку кэша',
	zh_CN='运行缓存清理',
	ja='キャッシュのクリーンアップを実行',
)

add(
	'Clear generated cache',
	es_ES='Vaciar caché generada',
	fr_FR='Vider le cache généré',
	de_DE='Erzeugten Cache leeren',
	nl_NL='Gegenereerde cache wissen',
	ru_RU='Очистить созданный кэш',
	zh_CN='清除生成的缓存',
	ja='生成キャッシュを消去',
)

add(
	'Delete generated cache files? Original uploads will be kept.',
	es_ES='¿Borrar los archivos de caché generados? Las subidas originales se conservarán.',
	fr_FR='Supprimer les fichiers de cache générés ? Les originaux seront conservés.',
	de_DE='Erzeugte Cache-Dateien löschen? Originale Uploads bleiben erhalten.',
	nl_NL='Gegenereerde cachebestanden verwijderen? Originele uploads blijven behouden.',
	ru_RU='Удалить созданные файлы кэша? Оригинальные загрузки сохранятся.',
	zh_CN='删除生成的缓存文件？原始上传会保留。',
	ja='生成されたキャッシュファイルを削除しますか？元のアップロードは残ります。',
)

add(
	'Generated image cache cleared. Original uploads were not deleted.',
	es_ES='Caché de imágenes generadas vaciada. Las subidas originales no se borraron.',
	fr_FR='Cache d’images générées vidé. Les originaux n’ont pas été supprimés.',
	de_DE='Cache erzeugter Bilder geleert. Originale Uploads wurden nicht gelöscht.',
	nl_NL='Cache met gegenereerde afbeeldingen gewist. Originele uploads zijn niet verwijderd.',
	ru_RU='Кэш созданных изображений очищен. Оригинальные загрузки не удалены.',
	zh_CN='已清除生成的图像缓存。原始上传未被删除。',
	ja='生成画像のキャッシュを消去しました。元のアップロードは削除していません。',
)

add(
	'Cache cleanup finished. Removed %d generated files. Original uploads were not deleted.',
	es_ES='Limpieza de caché terminada. Se eliminaron %d archivos generados. Las subidas originales no se borraron.',
	fr_FR='Nettoyage du cache terminé. %d fichiers générés supprimés. Les originaux n’ont pas été supprimés.',
	de_DE='Cache-Bereinigung abgeschlossen. %d erzeugte Dateien entfernt. Originale Uploads wurden nicht gelöscht.',
	nl_NL='Cacheopschoning voltooid. %d gegenereerde bestanden verwijderd. Originele uploads zijn niet verwijderd.',
	ru_RU='Очистка кэша завершена. Удалено созданных файлов: %d. Оригинальные загрузки не удалены.',
	zh_CN='缓存清理完成。已删除 %d 个生成文件。原始上传未被删除。',
	ja='キャッシュのクリーンアップが完了しました。生成ファイルを %d 件削除しました。元のアップロードは削除していません。',
)

add(
	'WebP delivery is enabled, but this server cannot encode WebP. Menagerie will use another available format.',
	es_ES='La entrega WebP está activada, pero este servidor no puede codificar WebP. Menagerie usará otro formato disponible.',
	fr_FR='La diffusion WebP est activée, mais ce serveur ne peut pas encoder le WebP. Menagerie utilisera un autre format disponible.',
	de_DE='WebP-Auslieferung ist aktiv, aber dieser Server kann WebP nicht kodieren. Menagerie verwendet ein anderes verfügbares Format.',
	nl_NL='WebP-levering is ingeschakeld, maar deze server kan WebP niet encoderen. Menagerie gebruikt een ander beschikbaar formaat.',
	ru_RU='Выдача WebP включена, но сервер не может кодировать WebP. Menagerie использует другой доступный формат.',
	zh_CN='已启用 WebP 交付，但此服务器无法编码 WebP。Menagerie 将改用其他可用格式。',
	ja='WebP 配信は有効ですが、このサーバーは WebP をエンコードできません。Menagerie は利用可能な別形式を使います。',
)

add(
	'AVIF delivery is enabled, but this server cannot encode AVIF. Menagerie will use another available format.',
	es_ES='La entrega AVIF está activada, pero este servidor no puede codificar AVIF. Menagerie usará otro formato disponible.',
	fr_FR='La diffusion AVIF est activée, mais ce serveur ne peut pas encoder l’AVIF. Menagerie utilisera un autre format disponible.',
	de_DE='AVIF-Auslieferung ist aktiv, aber dieser Server kann AVIF nicht kodieren. Menagerie verwendet ein anderes verfügbares Format.',
	nl_NL='AVIF-levering is ingeschakeld, maar deze server kan AVIF niet encoderen. Menagerie gebruikt een ander beschikbaar formaat.',
	ru_RU='Выдача AVIF включена, но сервер не может кодировать AVIF. Menagerie использует другой доступный формат.',
	zh_CN='已启用 AVIF 交付，但此服务器无法编码 AVIF。Menagerie 将改用其他可用格式。',
	ja='AVIF 配信は有効ですが、このサーバーは AVIF をエンコードできません。Menagerie は利用可能な別形式を使います。',
)

add(
	'You are not allowed to manage the image cache.',
	es_ES='No tienes permiso para gestionar la caché de imágenes.',
	fr_FR='Vous n’êtes pas autorisé à gérer le cache d’images.',
	de_DE='Du darfst den Bild-Cache nicht verwalten.',
	nl_NL='Je mag de afbeeldingscache niet beheren.',
	ru_RU='У вас нет прав управлять кэшем изображений.',
	zh_CN='你无权管理图像缓存。',
	ja='画像キャッシュを管理する権限がありません。',
)

add(
	"Image metadata",
	es_ES="Metadatos de la imagen",
	fr_FR="Métadonnées de l’image",
	de_DE="Bildmetadaten",
	nl_NL="Afbeeldingsmetadata",
	ru_RU="Метаданные изображения",
	zh_CN="图像元数据",
	ja="画像メタデータ",
)
add(
	"View metadata",
	es_ES="Ver metadatos",
	fr_FR="Voir les métadonnées",
	de_DE="Metadaten anzeigen",
	nl_NL="Metadata bekijken",
	ru_RU="Показать метаданные",
	zh_CN="查看元数据",
	ja="メタデータを表示",
)
add(
	"Menagerie image metadata",
	es_ES="Metadatos de imagen de Menagerie",
	fr_FR="Métadonnées d’image Menagerie",
	de_DE="Menagerie-Bildmetadaten",
	nl_NL="Menagerie-afbeeldingsmetadata",
	ru_RU="Метаданные изображения Menagerie",
	zh_CN="Menagerie 图像元数据",
	ja="Menagerie の画像メタデータ",
)
add(
	"Metadata is available for image attachments.",
	es_ES="Los metadatos están disponibles para los archivos de imagen.",
	fr_FR="Les métadonnées sont disponibles pour les fichiers image.",
	de_DE="Metadaten sind für Bildanhänge verfügbar.",
	nl_NL="Metadata is beschikbaar voor afbeeldingsbijlagen.",
	ru_RU="Метаданные доступны для вложений-изображений.",
	zh_CN="图像附件可以查看元数据。",
	ja="画像添付ファイルのメタデータを表示できます。",
)
add(
	"You cannot view this metadata.",
	es_ES="No puedes ver estos metadatos.",
	fr_FR="Vous ne pouvez pas voir ces métadonnées.",
	de_DE="Du kannst diese Metadaten nicht ansehen.",
	nl_NL="Je kunt deze metadata niet bekijken.",
	ru_RU="Вы не можете просматривать эти метаданные.",
	zh_CN="你无法查看这些元数据。",
	ja="このメタデータを表示する権限がありません。",
)
add(
	"Image not found.",
	es_ES="No se encontró la imagen.",
	fr_FR="Image introuvable.",
	de_DE="Bild nicht gefunden.",
	nl_NL="Afbeelding niet gevonden.",
	ru_RU="Изображение не найдено.",
	zh_CN="未找到图像。",
	ja="画像が見つかりません。",
)
add(
	"The image file could not be read.",
	es_ES="No se pudo leer el archivo de imagen.",
	fr_FR="Le fichier image n’a pas pu être lu.",
	de_DE="Die Bilddatei konnte nicht gelesen werden.",
	nl_NL="Het afbeeldingsbestand kon niet worden gelezen.",
	ru_RU="Не удалось прочитать файл изображения.",
	zh_CN="无法读取图像文件。",
	ja="画像ファイルを読み取れませんでした。",
)
add(
	"Remove GPS location from new images",
	es_ES="Quitar la ubicación GPS de las imágenes nuevas",
	fr_FR="Supprimer la localisation GPS des nouvelles images",
	de_DE="GPS-Standort aus neuen Bildern entfernen",
	nl_NL="GPS-locatie uit nieuwe afbeeldingen verwijderen",
	ru_RU="Удалять GPS-местоположение из новых изображений",
	zh_CN="从新图像中移除 GPS 位置",
	ja="新しい画像から GPS 位置情報を削除",
)
add(
	"Strip GPS latitude, longitude, altitude, time, direction, and matching XMP/IPTC location data from new JPEG, PNG, WebP, and AVIF uploads, and from copies Menagerie later converts or generates. Copyright and creator stay. Existing library files are not rewritten until they are processed. If a file cannot be verified clean, Menagerie does not mark it clean and does not serve it publicly.",
	es_ES="Quita la latitud, longitud, altitud, hora, dirección GPS y los datos de ubicación XMP/IPTC equivalentes de las subidas nuevas JPEG, PNG, WebP y AVIF, y de las copias que Menagerie convierta o genere después. Se conservan el copyright y el autor. Los archivos que ya están en la biblioteca no se reescriben hasta que se procesan. Si un archivo no se puede verificar como limpio, Menagerie no lo marca como limpio y no lo sirve públicamente.",
	fr_FR="Supprime la latitude, la longitude, l’altitude, l’heure, la direction GPS et les données de localisation XMP/IPTC correspondantes des nouveaux envois JPEG, PNG, WebP et AVIF, ainsi que des copies que Menagerie convertit ou génère ensuite. Le copyright et l’auteur sont conservés. Les fichiers déjà présents dans la bibliothèque ne sont pas réécrits tant qu’ils ne sont pas traités. Si un fichier ne peut pas être vérifié comme propre, Menagerie ne le marque pas comme propre et ne le diffuse pas publiquement.",
	de_DE="Entfernt GPS-Breite, -Länge, -Höhe, -Zeit, -Richtung und passende XMP/IPTC-Ortsdaten aus neuen JPEG-, PNG-, WebP- und AVIF-Uploads sowie aus Kopien, die Menagerie später konvertiert oder erzeugt. Urheberrecht und Urheber bleiben erhalten. Vorhandene Mediathek-Dateien werden erst umgeschrieben, wenn sie verarbeitet werden. Wenn eine Datei nicht als bereinigt bestätigt werden kann, markiert Menagerie sie nicht als bereinigt und liefert sie nicht öffentlich aus.",
	nl_NL="Verwijdert GPS-breedtegraad, lengtegraad, hoogte, tijd, richting en bijbehorende XMP/IPTC-locatiegegevens uit nieuwe JPEG-, PNG-, WebP- en AVIF-uploads, en uit kopieën die Menagerie later converteert of genereert. Copyright en maker blijven behouden. Bestaande bibliotheekbestanden worden niet herschreven totdat ze worden verwerkt. Als een bestand niet als schoon kan worden geverifieerd, markeert Menagerie het niet als schoon en serveert het niet openbaar.",
	ru_RU="Удаляет GPS-широту, долготу, высоту, время, направление и соответствующие данные местоположения XMP/IPTC из новых загрузок JPEG, PNG, WebP и AVIF, а также из копий, которые Menagerie позже конвертирует или создаёт. Авторские права и автор сохраняются. Существующие файлы библиотеки не перезаписываются, пока их не обработают. Если файл нельзя подтвердить как очищенный, Menagerie не помечает его как очищенный и не отдаёт его публично.",
	zh_CN="从新的 JPEG、PNG、WebP 和 AVIF 上传中，以及 Menagerie 之后转换或生成的副本中，去除 GPS 纬度、经度、海拔、时间、方向以及对应的 XMP/IPTC 位置数据。版权和创作者信息会保留。媒体库中已有的文件在被处理之前不会被改写。如果无法确认文件已清理干净，Menagerie 不会将其标为已清理，也不会公开提供该文件。",
	ja="新しい JPEG、PNG、WebP、AVIF のアップロードと、Menagerie が後から変換または生成するコピーから、GPS の緯度・経度・高度・時刻・方向、および対応する XMP/IPTC の位置情報を削除します。著作権と作成者は残します。既存のライブラリファイルは処理されるまで書き換えません。クリーンだと確認できないファイルは、クリーンとは表示せず、公開配信もしません。",
)
add(
	"Loading metadata…",
	es_ES="Cargando metadatos…",
	fr_FR="Chargement des métadonnées…",
	de_DE="Metadaten werden geladen…",
	nl_NL="Metadata laden…",
	ru_RU="Загрузка метаданных…",
	zh_CN="正在加载元数据…",
	ja="メタデータを読み込み中…",
)
add(
	"Metadata could not be loaded.",
	es_ES="No se pudieron cargar los metadatos.",
	fr_FR="Les métadonnées n’ont pas pu être chargées.",
	de_DE="Metadaten konnten nicht geladen werden.",
	nl_NL="Metadata kon niet worden geladen.",
	ru_RU="Не удалось загрузить метаданные.",
	zh_CN="无法加载元数据。",
	ja="メタデータを読み込めませんでした。",
)
add(
	"Privacy status",
	es_ES="Estado de privacidad",
	fr_FR="État de confidentialité",
	de_DE="Datenschutzstatus",
	nl_NL="Privacystatus",
	ru_RU="Статус конфиденциальности",
	zh_CN="隐私状态",
	ja="プライバシー状態",
)
add(
	"GPS removed and verified.",
	es_ES="GPS eliminado y verificado.",
	fr_FR="GPS supprimé et vérifié.",
	de_DE="GPS entfernt und bestätigt.",
	nl_NL="GPS verwijderd en geverifieerd.",
	ru_RU="GPS удалён и проверен.",
	zh_CN="已移除并验证 GPS。",
	ja="GPS を削除し、確認しました。",
)
add(
	"GPS could not be verified as removed.",
	es_ES="No se pudo verificar que el GPS se hubiera eliminado.",
	fr_FR="Impossible de vérifier que le GPS a été supprimé.",
	de_DE="Es konnte nicht bestätigt werden, dass GPS entfernt wurde.",
	nl_NL="Er kon niet worden geverifieerd dat GPS is verwijderd.",
	ru_RU="Не удалось подтвердить, что GPS удалён.",
	zh_CN="无法确认 GPS 已被移除。",
	ja="GPS が削除されたことを確認できませんでした。",
)
add(
	"This file still contains location metadata.",
	es_ES="Este archivo todavía contiene metadatos de ubicación.",
	fr_FR="Ce fichier contient encore des métadonnées de localisation.",
	de_DE="Diese Datei enthält noch Standortmetadaten.",
	nl_NL="Dit bestand bevat nog locatiemetadata.",
	ru_RU="Этот файл всё ещё содержит метаданные местоположения.",
	zh_CN="此文件仍包含位置元数据。",
	ja="このファイルにはまだ位置メタデータがあります。",
)
add(
	"No location metadata found in this file.",
	es_ES="No se encontraron metadatos de ubicación en este archivo.",
	fr_FR="Aucune métadonnée de localisation n’a été trouvée dans ce fichier.",
	de_DE="In dieser Datei wurden keine Standortmetadaten gefunden.",
	nl_NL="In dit bestand is geen locatiemetadata gevonden.",
	ru_RU="В этом файле не найдены метаданные местоположения.",
	zh_CN="此文件中未找到位置元数据。",
	ja="このファイルに位置メタデータは見つかりませんでした。",
)
add(
	"None",
	es_ES="Ninguno",
	fr_FR="Aucun",
	de_DE="Keine",
	nl_NL="Geen",
	ru_RU="Нет",
	zh_CN="无",
	ja="なし",
)
add(
	"Metadata could not be read.",
	es_ES="No se pudieron leer los metadatos.",
	fr_FR="Les métadonnées n’ont pas pu être lues.",
	de_DE="Metadaten konnten nicht gelesen werden.",
	nl_NL="Metadata kon niet worden gelezen.",
	ru_RU="Не удалось прочитать метаданные.",
	zh_CN="无法读取元数据。",
	ja="メタデータを読み取れませんでした。",
)
add(
	"GPS location could not be removed from the converted image.",
	es_ES="No se pudo quitar la ubicación GPS de la imagen convertida.",
	fr_FR="La localisation GPS n’a pas pu être supprimée de l’image convertie.",
	de_DE="Der GPS-Standort konnte nicht aus dem konvertierten Bild entfernt werden.",
	nl_NL="De GPS-locatie kon niet uit de geconverteerde afbeelding worden verwijderd.",
	ru_RU="Не удалось удалить GPS-местоположение из преобразованного изображения.",
	zh_CN="无法从转换后的图像中移除 GPS 位置。",
	ja="変換後の画像から GPS 位置情報を削除できませんでした。",
)
add(
	"Unexpected error while cleaning this image.",
	es_ES="Error inesperado al limpiar esta imagen.",
	fr_FR="Erreur inattendue lors du nettoyage de cette image.",
	de_DE="Unerwarteter Fehler beim Bereinigen dieses Bildes.",
	nl_NL="Onverwachte fout bij het opschonen van deze afbeelding.",
	ru_RU="Непредвиденная ошибка при очистке этого изображения.",
	zh_CN="清理此图片时发生意外错误。",
	ja="この画像のクリーンアップ中に予期しないエラーが発生しました。",
)
add(
	"You are not allowed to clean up thumbnails.",
	es_ES="No tienes permiso para limpiar miniaturas.",
	fr_FR="Vous n’êtes pas autorisé à nettoyer les miniatures.",
	de_DE="Sie dürfen keine Miniaturansichten bereinigen.",
	nl_NL="Je mag geen miniaturen opschonen.",
	ru_RU="Вам не разрешено очищать миниатюры.",
	zh_CN="您无权清理缩略图。",
	ja="サムネイルをクリーンアップする権限がありません。",
)
add(
	"Turn on on-demand image generation before running cleanup.",
	es_ES="Activa la generación de imágenes bajo demanda antes de ejecutar la limpieza.",
	fr_FR="Activez la génération d’images à la demande avant de lancer le nettoyage.",
	de_DE="Aktivieren Sie die bedarfsgesteuerte Bilderzeugung, bevor Sie die Bereinigung starten.",
	nl_NL="Schakel afbeeldingen op aanvraag in voordat je de opschoning start.",
	ru_RU="Включите генерацию изображений по запросу перед запуском очистки.",
	zh_CN="请先开启按需图片生成，然后再运行清理。",
	ja="クリーンアップを実行する前に、オンデマンド画像生成をオンにしてください。",
)
add(
	"Menagerie tools",
	es_ES="Herramientas de Menagerie",
	fr_FR="Outils Menagerie",
	de_DE="Menagerie-Werkzeuge",
	nl_NL="Menagerie-gereedschap",
	ru_RU="Инструменты Menagerie",
	zh_CN="Menagerie 工具",
	ja="Menagerie ツール",
)
add(
	"Thumbnail Cleanup",
	es_ES="Limpieza de miniaturas",
	fr_FR="Nettoyage des miniatures",
	de_DE="Miniaturansichten bereinigen",
	nl_NL="Miniaturen opschonen",
	ru_RU="Очистка миниатюр",
	zh_CN="缩略图清理",
	ja="サムネイルのクリーンアップ",
)
add(
	"Delete WordPress thumbnail files already in the Media Library. Originals, attachment posts, and full JPEG companions stay. After this, Menagerie creates sizes on demand and stores them in the cache.",
	es_ES="Elimina los archivos de miniaturas de WordPress que ya están en la biblioteca de medios. Los originales, las entradas de adjuntos y los compañeros JPEG completos se conservan. Después, Menagerie crea los tamaños bajo demanda y los guarda en la caché.",
	fr_FR="Supprime les fichiers de miniatures WordPress déjà présents dans la médiathèque. Les originaux, les articles d’attachement et les compagnons JPEG complets restent. Ensuite, Menagerie crée les tailles à la demande et les stocke dans le cache.",
	de_DE="Löscht WordPress-Miniaturdateien, die bereits in der Mediathek liegen. Originale, Anhangsbeiträge und vollständige JPEG-Begleiter bleiben erhalten. Danach erzeugt Menagerie Größen bei Bedarf und speichert sie im Cache.",
	nl_NL="Verwijdert WordPress-miniatuurbestanden die al in de mediabibliotheek staan. Originelen, bijlageberichten en volledige JPEG-companions blijven. Daarna maakt Menagerie formaten op aanvraag en slaat ze op in de cache.",
	ru_RU="Удаляет файлы миниатюр WordPress, которые уже есть в медиатеке. Оригиналы, записи вложений и полные JPEG-компаньоны сохраняются. После этого Menagerie создаёт размеры по запросу и хранит их в кэше.",
	zh_CN="删除媒体库中已有的 WordPress 缩略图文件。原图、附件文章和完整 JPEG 配套会保留。之后 Menagerie 会按需创建尺寸并保存在缓存中。",
	ja="メディアライブラリにある WordPress のサムネイルファイルを削除します。オリジナル、添付投稿、フルサイズの JPEG コンパニオンは残ります。その後 Menagerie はオンデマンドでサイズを作成し、キャッシュに保存します。",
)
add(
	"Direct links to old thumbnail files can 404 after cleanup, including CSS backgrounds and hotlinked -300x200.jpg URLs. Those files stay missing until a page Menagerie can rewrite requests the size again.",
	es_ES="Los enlaces directos a miniaturas antiguas pueden devolver 404 después de la limpieza, incluidos fondos CSS y URL enlazadas como -300x200.jpg. Esos archivos siguen faltando hasta que una página que Menagerie puede reescribir vuelva a pedir ese tamaño.",
	fr_FR="Les liens directs vers d’anciennes miniatures peuvent renvoyer 404 après le nettoyage, y compris les arrière-plans CSS et les URL liées comme -300x200.jpg. Ces fichiers restent absents jusqu’à ce qu’une page que Menagerie peut réécrire redemande cette taille.",
	de_DE="Direkte Links zu alten Miniaturdateien können nach der Bereinigung 404 liefern, einschließlich CSS-Hintergründen und hotlinked -300x200.jpg-URLs. Diese Dateien fehlen, bis eine Seite, die Menagerie umschreiben kann, die Größe erneut anfordert.",
	nl_NL="Directe links naar oude miniatuurbestanden kunnen na het opschonen 404 geven, inclusief CSS-achtergronden en hotlinked -300x200.jpg-URL’s. Die bestanden blijven ontbreken tot een pagina die Menagerie kan herschrijven het formaat opnieuw vraagt.",
	ru_RU="Прямые ссылки на старые миниатюры после очистки могут возвращать 404, включая CSS-фоны и внешние URL вида -300x200.jpg. Эти файлы остаются отсутствующими, пока страница, которую Menagerie может переписать, снова не запросит этот размер.",
	zh_CN="清理后，旧缩略图的直接链接可能返回 404，包括 CSS 背景和热链的 -300x200.jpg 网址。这些文件会一直缺失，直到 Menagerie 能改写的页面再次请求该尺寸。",
	ja="クリーンアップ後、古いサムネイルファイルへの直接リンクは 404 になることがあります。CSS 背景やホットリンクされた -300x200.jpg の URL も含まれます。Menagerie が書き換えできるページがそのサイズを再度要求するまで、それらのファイルは見つかりません。",
)
add(
	"Turn on on-demand image generation before running cleanup. Otherwise pages that ask for a missing size can break.",
	es_ES="Activa la generación de imágenes bajo demanda antes de ejecutar la limpieza. Si no, las páginas que pidan un tamaño que falta pueden fallar.",
	fr_FR="Activez la génération d’images à la demande avant de lancer le nettoyage. Sinon, les pages qui demandent une taille manquante peuvent casser.",
	de_DE="Aktivieren Sie die bedarfsgesteuerte Bilderzeugung, bevor Sie die Bereinigung starten. Sonst können Seiten fehlschlagen, die eine fehlende Größe anfordern.",
	nl_NL="Schakel afbeeldingen op aanvraag in voordat je de opschoning start. Anders kunnen pagina’s die een ontbrekend formaat vragen, kapotgaan.",
	ru_RU="Включите генерацию изображений по запросу перед запуском очистки. Иначе страницы, которые запрашивают отсутствующий размер, могут сломаться.",
	zh_CN="请先开启按需图片生成，然后再运行清理。否则请求缺失尺寸的页面可能会出错。",
	ja="クリーンアップを実行する前に、オンデマンド画像生成をオンにしてください。そうしないと、不足しているサイズを要求するページが壊れることがあります。",
)
add(
	"Open Settings > Menagerie",
	es_ES="Abrir Ajustes > Menagerie",
	fr_FR="Ouvrir Réglages > Menagerie",
	de_DE="Einstellungen > Menagerie öffnen",
	nl_NL="Instellingen > Menagerie openen",
	ru_RU="Открыть Настройки > Menagerie",
	zh_CN="打开 设置 > Menagerie",
	ja="設定 > Menagerie を開く",
)
add(
	"Clean up thumbnails",
	es_ES="Limpiar miniaturas",
	fr_FR="Nettoyer les miniatures",
	de_DE="Miniaturansichten bereinigen",
	nl_NL="Miniaturen opschonen",
	ru_RU="Очистить миниатюры",
	zh_CN="清理缩略图",
	ja="サムネイルをクリーンアップ",
)
add(
	"Cleaning %1$s of %2$s…",
	es_ES="Limpiando %1$s de %2$s…",
	fr_FR="Nettoyage de %1$s sur %2$s…",
	de_DE="Bereinige %1$s von %2$s…",
	nl_NL="%1$s van %2$s opschonen…",
	ru_RU="Очистка %1$s из %2$s…",
	zh_CN="正在清理 %1$s / %2$s…",
	ja="%2$s 件中 %1$s 件をクリーンアップしています…",
)
add(
	"Cleanup finished.",
	es_ES="Limpieza terminada.",
	fr_FR="Nettoyage terminé.",
	de_DE="Bereinigung abgeschlossen.",
	nl_NL="Opschonen voltooid.",
	ru_RU="Очистка завершена.",
	zh_CN="清理完成。",
	ja="クリーンアップが完了しました。",
)
add(
	"Delete existing WordPress thumbnails for every image in the Media Library? Originals stay. This cannot be undone.",
	es_ES="¿Eliminar las miniaturas de WordPress existentes de todas las imágenes de la biblioteca de medios? Los originales se conservan. Esto no se puede deshacer.",
	fr_FR="Supprimer les miniatures WordPress existantes de toutes les images de la médiathèque ? Les originaux restent. Cette action est irréversible.",
	de_DE="Vorhandene WordPress-Miniaturansichten für jedes Bild in der Mediathek löschen? Originale bleiben erhalten. Dies kann nicht rückgängig gemacht werden.",
	nl_NL="Bestaande WordPress-miniaturen verwijderen voor elke afbeelding in de mediabibliotheek? Originelen blijven. Dit kan niet ongedaan worden gemaakt.",
	ru_RU="Удалить существующие миниатюры WordPress для всех изображений в медиатеке? Оригиналы сохраняются. Это действие нельзя отменить.",
	zh_CN="删除媒体库中每张图片的现有 WordPress 缩略图？原图会保留。此操作无法撤销。",
	ja="メディアライブラリのすべての画像について、既存の WordPress サムネイルを削除しますか？オリジナルは残ります。この操作は元に戻せません。",
)
add(
	"Cleaned: %d",
	es_ES="Limpiadas: %d",
	fr_FR="Nettoyées : %d",
	de_DE="Bereinigt: %d",
	nl_NL="Opgeschoond: %d",
	ru_RU="Очищено: %d",
	zh_CN="已清理：%d",
	ja="クリーンアップ済み: %d",
)
add(
	"Failed cleanups",
	es_ES="Limpiezas fallidas",
	fr_FR="Nettoyages échoués",
	de_DE="Fehlgeschlagene Bereinigungen",
	nl_NL="Mislukte opschoningen",
	ru_RU="Неудачные очистки",
	zh_CN="清理失败",
	ja="クリーンアップに失敗",
)
add(
	"On-demand image generation must be on before thumbnails can be cleaned up.",
	es_ES="La generación de imágenes bajo demanda debe estar activa antes de limpiar las miniaturas.",
	fr_FR="La génération d’images à la demande doit être activée avant de pouvoir nettoyer les miniatures.",
	de_DE="Die bedarfsgesteuerte Bilderzeugung muss aktiv sein, bevor Miniaturansichten bereinigt werden können.",
	nl_NL="Afbeeldingen op aanvraag moet aan staan voordat miniaturen kunnen worden opgeschoond.",
	ru_RU="Генерация изображений по запросу должна быть включена, прежде чем можно будет очистить миниатюры.",
	zh_CN="清理缩略图之前必须开启按需图片生成。",
	ja="サムネイルをクリーンアップする前に、オンデマンド画像生成をオンにする必要があります。",
)
add(
	"Not an image attachment.",
	es_ES="No es un adjunto de imagen.",
	fr_FR="Ce n’est pas une pièce jointe image.",
	de_DE="Kein Bildanhang.",
	nl_NL="Geen afbeeldingsbijlage.",
	ru_RU="Это не вложение-изображение.",
	zh_CN="不是图片附件。",
	ja="画像の添付ファイルではありません。",
)
add(
	"Uploads folder is not available.",
	es_ES="La carpeta de subidas no está disponible.",
	fr_FR="Le dossier des téléversements n’est pas disponible.",
	de_DE="Der Upload-Ordner ist nicht verfügbar.",
	nl_NL="De uploadmap is niet beschikbaar.",
	ru_RU="Папка загрузок недоступна.",
	zh_CN="上传文件夹不可用。",
	ja="アップロードフォルダーを利用できません。",
)
add(
	"Attachment file is outside the uploads folder.",
	es_ES="El archivo del adjunto está fuera de la carpeta de subidas.",
	fr_FR="Le fichier de la pièce jointe se trouve hors du dossier des téléversements.",
	de_DE="Die Anhangsdatei liegt außerhalb des Upload-Ordners.",
	nl_NL="Het bijlagebestand staat buiten de uploadmap.",
	ru_RU="Файл вложения находится вне папки загрузок.",
	zh_CN="附件文件位于上传文件夹之外。",
	ja="添付ファイルがアップロードフォルダーの外にあります。",
)
add(
	"GIF and SVG files are left alone.",
	es_ES="Los archivos GIF y SVG no se modifican.",
	fr_FR="Les fichiers GIF et SVG restent inchangés.",
	de_DE="GIF- und SVG-Dateien bleiben unverändert.",
	nl_NL="GIF- en SVG-bestanden blijven ongemoeid.",
	ru_RU="Файлы GIF и SVG не изменяются.",
	zh_CN="GIF 和 SVG 文件保持不变。",
	ja="GIF と SVG ファイルはそのままにします。",
)
add(
	"Some thumbnail files could not be deleted.",
	es_ES="No se pudieron eliminar algunos archivos de miniaturas.",
	fr_FR="Certains fichiers de miniatures n’ont pas pu être supprimés.",
	de_DE="Einige Miniaturdateien konnten nicht gelöscht werden.",
	nl_NL="Sommige miniatuurbestanden konden niet worden verwijderd.",
	ru_RU="Некоторые файлы миниатюр не удалось удалить.",
	zh_CN="部分缩略图文件无法删除。",
	ja="一部のサムネイルファイルを削除できませんでした。",
)
add(
	"No thumbnail files to remove.",
	es_ES="No hay archivos de miniaturas que eliminar.",
	fr_FR="Aucun fichier de miniature à supprimer.",
	de_DE="Keine Miniaturdateien zum Entfernen.",
	nl_NL="Geen miniatuurbestanden om te verwijderen.",
	ru_RU="Нет файлов миниатюр для удаления.",
	zh_CN="没有可删除的缩略图文件。",
	ja="削除するサムネイルファイルはありません。",
)
add(
	"Thumbnails removed.",
	es_ES="Miniaturas eliminadas.",
	fr_FR="Miniatures supprimées.",
	de_DE="Miniaturansichten entfernt.",
	nl_NL="Miniaturen verwijderd.",
	ru_RU="Миниатюры удалены.",
	zh_CN="缩略图已删除。",
	ja="サムネイルを削除しました。",
)

LOCALES = {
	"es_ES": "Spanish",
	"fr_FR": "French",
	"de_DE": "German",
	"nl_NL": "Dutch",
	"ru_RU": "Russian",
	"zh_CN": "Chinese (Simplified)",
	"ja": "Japanese",
}

# WordPress uses `ja`; some hosts set `ja_JP` — ship an alias of the same catalog.
LOCALE_ALIASES = {
	"ja_JP": "ja",
}


def main() -> None:
	entries = parse_pot(POT)
	missing: dict[str, list[str]] = {loc: [] for loc in LOCALES}

	for locale, lang_name in LOCALES.items():
		# Translation lookup key: ja_JP alias shares ja strings.
		lookup = locale
		parts = [
			"# Copyright (C) 2026 Billy Wilcosky",
			"# This file is distributed under the same license as the Menagerie package.",
			f"# Menagerie {lang_name} translation.",
			"#",
			'msgid ""',
			'msgstr ""',
			'"Project-Id-Version: Menagerie 3.2.1\\n"',
			'"Report-Msgid-Bugs-To: https://wilcosky.com\\n"',
			'"POT-Creation-Date: 2026-11-07\\n"',
			'"PO-Revision-Date: 2026-11-07 12:00-0500\\n"',
			'"Last-Translator: Menagerie\\n"',
			f'"Language-Team: {lang_name}\\n"',
			f'"Language: {locale}\\n"',
			'"MIME-Version: 1.0\\n"',
			'"Content-Type: text/plain; charset=UTF-8\\n"',
			'"Content-Transfer-Encoding: 8bit\\n"',
			'"X-Domain: menagerie\\n"',
			"",
		]
		for msgid, flags, comments in entries:
			trans = T.get(msgid, {}).get(lookup)
			if not trans:
				missing[locale].append(msgid)
				trans = msgid  # fallback should not happen
			for c in comments:
				parts.append(c)
			if flags:
				parts.append(f"#, {flags}")
			parts.append(format_msgid(msgid))
			parts.append(format_msgstr(trans))
			parts.append("")

		po_path = LANG_DIR / f"menagerie-{locale}.po"
		po_path.write_text("\n".join(parts) + "\n", encoding="utf-8")
		mo_path = LANG_DIR / f"menagerie-{locale}.mo"
		subprocess.run(["msgfmt", "-o", str(mo_path), str(po_path)], check=True)
		print(f"Wrote {po_path.name} + {mo_path.name} ({len(entries)} strings)")

	for alias, source in LOCALE_ALIASES.items():
		src_po = LANG_DIR / f"menagerie-{source}.po"
		src_mo = LANG_DIR / f"menagerie-{source}.mo"
		alias_po = LANG_DIR / f"menagerie-{alias}.po"
		alias_mo = LANG_DIR / f"menagerie-{alias}.mo"
		text = src_po.read_text(encoding="utf-8")
		text = text.replace(f'"Language: {source}\\n"', f'"Language: {alias}\\n"', 1)
		alias_po.write_text(text, encoding="utf-8")
		subprocess.run(["msgfmt", "-o", str(alias_mo), str(alias_po)], check=True)
		print(f"Wrote alias {alias_po.name} + {alias_mo.name} (from {source})")

	any_missing = False
	for locale, msgs in missing.items():
		if msgs:
			any_missing = True
			print(f"MISSING {locale}: {len(msgs)}")
			for m in msgs:
				print("  -", m[:80])
	if any_missing:
		raise SystemExit(1)
	print("All locales 100% translated.")


if __name__ == "__main__":
	main()
