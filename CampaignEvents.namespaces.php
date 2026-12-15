<?php

declare( strict_types=1 );

/**
 * Namespace name definitions
 *
 * @file
 * @ingroup Extensions
 */

$namespaceNames = [];

// For wikis where the extension is not installed
if ( !defined( 'NS_EVENT' ) ) {
	define( 'NS_EVENT', 1728 );
	define( 'NS_EVENT_TALK', 1729 );
}

$namespaceNames['en'] = [
	NS_EVENT => 'Event',
	NS_EVENT_TALK => 'Event_talk',
];

$namespaceNames['ar'] = [
	NS_EVENT => 'فعالية',
	NS_EVENT_TALK => 'نقاش_فعالية',
];

$namespaceNames['az'] = [
	NS_EVENT => 'Tədbir',
	NS_EVENT_TALK => 'Tədbir_müzakirəsi'
];

$namespaceNames['bew'] = [
	NS_EVENT => 'Pegelaran',
	NS_EVENT_TALK => 'Kongko_Pegelaran'
];

$namespaceNames['bn'] = [
	NS_EVENT => 'ইভেন্ট',
	NS_EVENT_TALK => 'ইভেন্ট_আলোচনা',
];

$namespaceNames['de'] = [
	NS_EVENT => 'Veranstaltung',
	NS_EVENT_TALK => 'Veranstaltung_Diskussion',
];

$namespaceNames['es'] = [
	NS_EVENT => 'Evento',
	NS_EVENT_TALK => 'Evento_discusión',
];

$namespaceNames['et'] = [
	NS_EVENT => 'Üritus',
	NS_EVENT_TALK => 'Ürituse_arutelu',
];

$namespaceNames['he'] = [
	NS_EVENT => 'אירוע',
	NS_EVENT_TALK => 'שיחת_אירוע',
];

$namespaceNames['ia'] = [
	NS_EVENT => 'Evento',
	NS_EVENT_TALK => 'Discussion_Evento',
];

$namespaceNames['id'] = [
	NS_EVENT => 'Acara',
	NS_EVENT_TALK => 'Pembicaraan_Acara',
];

$namespaceNames['it'] = [
	NS_EVENT => 'Evento',
	NS_EVENT_TALK => 'Discussioni_evento',
];

$namespaceNames['ko'] = [
	NS_EVENT => '행사',
	NS_EVENT_TALK => '행사토론',
];

$namespaceNames['lkt'] = [
	NS_EVENT => 'Wóakhipȟa',
	NS_EVENT_TALK => 'Wóakhipȟa_wóakhiye',
];

$namespaceNames['ms'] = [
	NS_EVENT => 'Acara',
	NS_EVENT_TALK => 'Perbincangan_acara',
];

$namespaceNames['nb'] = [
	NS_EVENT => 'Arrangement',
	NS_EVENT_TALK => 'Arrangementsdiskusjon',
];

$namespaceNames['nia'] = [
	NS_EVENT => 'Acara',
	NS_EVENT_TALK => 'Huhuo_Acara',
];

$namespaceNames['nn'] = [
	NS_EVENT => 'Arrangement',
	NS_EVENT_TALK => 'Arrangementsdiskusjon',
];

$namespaceNames['pl'] = [
	NS_EVENT => 'Wydarzenie',
	NS_EVENT_TALK => 'Dyskusja_wydarzenia',
];

$namespaceNames['ps'] = [
	NS_EVENT => 'پېښه',
	NS_EVENT_TALK => 'د_پېښې_خبرې_اترې',
];

$namespaceNames['pt'] = [
	NS_EVENT => 'Evento',
	NS_EVENT_TALK => 'Evento_Discussão',
];

$namespaceNames['sk'] = [
	NS_EVENT => 'Podujatie',
	NS_EVENT_TALK => 'Diskusia_k_podujatiu',
];

$namespaceNames['sl'] = [
	NS_EVENT => 'Dogodek',
	NS_EVENT_TALK => 'Pogovor_o_dogodku',
];

$namespaceNames['sr'] = [
	NS_EVENT => 'Догађај',
	NS_EVENT_TALK => 'Разговор_о_догађају',
];

$namespaceNames['uk'] = [
	NS_EVENT => 'Подія',
	NS_EVENT_TALK => 'Обговорення_події',
];

$namespaceNames['vi'] = [
	NS_EVENT => 'Sự_kiện',
	NS_EVENT_TALK => 'Thảo_luận_Sự_kiện',
];

$namespaceNames['zh'] = [
	NS_EVENT => 'Event',
	NS_EVENT_TALK => 'Event_talk',
];

$namespaceNames['zh-hans'] = [
	NS_EVENT => '活动',
	NS_EVENT_TALK => '活动讨论',
];

$namespaceNames['zh-hant'] = [
	NS_EVENT => '活動',
	NS_EVENT_TALK => '活動討論',
];
