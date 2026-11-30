<?php
declare(strict_types=1);

function render_print_document(array $rps, array $teamNames, bool $showPrintButton = true): void
{
  $identity = $rps['identitas'];
  $authorization = $rps['otorisasi'];
  $content = $rps['konten'];
  foreach (['deskripsi', 'cpl', 'ikCpl', 'tujuan', 'kad', 'pokokBahasan', 'penilaian', 'referensiUtama', 'referensiPendukung', 'rincianSesi'] as $key) {
    if (!is_array($content[$key] ?? null)) {
      $content[$key] = [];
    }
  }
  $sessions = array_values(array_filter($content['rincianSesi'], 'is_array'));
  $assessments = array_values(array_filter($content['penilaian'], 'is_array'));
  $assessmentCode = static function (string $prefix, $value): string {
    $number = trim((string) $value);
    return $number === '' ? '-' : $prefix . ' ' . $number;
  };
  $kadByCode = [];
  foreach ($content['kad'] as $item) {
    if (is_array($item)) {
      $rawKadCode = mb_strtolower(trim((string) ($item['kode'] ?? '')), 'UTF-8');
      $kadDesc = (string) ($item['deskripsi'] ?? '');
      if ($rawKadCode !== '') {
        $cleanNum = trim((string) preg_replace('/\A(?:kad|sub-?cpmk)\s*/iu', '', $rawKadCode));
        $kadByCode[$rawKadCode] = $kadDesc;
        if ($cleanNum !== '') {
          $kadByCode[$cleanNum] = $kadDesc;
          $kadByCode['kad ' . $cleanNum] = $kadDesc;
          $kadByCode['sub-cpmk ' . $cleanNum] = $kadDesc;
          $kadByCode['sub cpmk ' . $cleanNum] = $kadDesc;
        }
      }
    }
  }
  $topics = [];
  foreach (array_values(array_filter($content['pokokBahasan'], 'is_array')) as $index => $item) {
    $item['_number'] = $index + 1;
    $topics[mb_strtolower(trim((string) ($item['kode'] ?? '')), 'UTF-8')] = $item;
    $topics[mb_strtolower(trim((string) ($item['nama'] ?? '')), 'UTF-8')] = $item;
  }
  $effectiveModality = static function (array $session, array $content): array {
    $values = [];
    foreach ([
      'modalitas' => 'Modalitas',
      'bentuk' => 'Bentuk Pembelajaran (BP)',
      'strategi' => 'Strategi Pembelajaran (SP)',
      'metode' => 'Metode Pembelajaran (MP)',
      'mediaPembelajaran' => 'Media Pembelajaran',
      'sumberBelajar' => 'Sumber Belajar',
    ] as $key => $label) {
      $value = trim((string) ($session[$key] ?? ''));
      if ($value === '' && in_array($key, ['mediaPembelajaran', 'sumberBelajar'], true)) {
        $value = trim((string) ($content[$key] ?? ''));
      }
      if ($value !== '') {
        $values[$label] = $value;
      }
    }
    return $values;
  };
  $lines = static function ($value): array {
    $result = preg_split('/\R/u', trim((string) ($value ?? ''))) ?: [];
    return array_values(array_filter(array_map('trim', $result), static fn(string $line): bool => $line !== ''));
  };
  $printLines = static function ($value) use ($lines): string {
    $valueLines = $lines($value);
    return $valueLines
      ? implode('<br>', array_map('e', $valueLines))
      : '<span class="print-empty">-</span>';
  };
  $printCriteriaText = static function ($value): string {
    $segments = preg_split('/(\([^()]*\))/u', (string) ($value ?? ''), -1, PREG_SPLIT_DELIM_CAPTURE);
    if ($segments === false) {
      return e((string) ($value ?? ''));
    }
    foreach ($segments as &$segment) {
      if (strlen($segment) >= 2 && $segment[0] === '(' && substr($segment, -1) === ')') {
        $segment = '(' . '<span class="print-red">' . e(substr($segment, 1, -1)) . '</span>' . ')';
      } else {
        $segment = e($segment);
      }
    }
    unset($segment);
    return implode('', $segments);
  };
  $printCriteriaLines = static function ($value) use ($lines, $printCriteriaText): string {
    $valueLines = $lines($value);
    return $valueLines
      ? implode('<br>', array_map($printCriteriaText, $valueLines))
      : '<span class="print-empty">-</span>';
  };
  $dateValue = $identity['tanggalPenyusunan'] ?? null;
  $dateTimestamp = $dateValue ? strtotime((string) $dateValue) : false;
  $monthNames = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
  $formattedDate = $dateTimestamp
    ? date('j', $dateTimestamp) . ' ' . $monthNames[(int) date('n', $dateTimestamp)] . ' ' . date('Y', $dateTimestamp)
    : '-';
  $revisionDates = [];
  if (($rps['status'] ?? '') !== 'approved') {
    $reviewHistory = is_array($rps['review']['history'] ?? null) ? $rps['review']['history'] : [];
    foreach ($reviewHistory as $reviewEntry) {
      if (!is_array($reviewEntry) || ($reviewEntry['aksi'] ?? '') !== 'revisi') {
        continue;
      }
      $revisionTimestamp = strtotime((string) ($reviewEntry['tanggal'] ?? ''));
      if ($revisionTimestamp === false) {
        continue;
      }
      $revisionDates[] = date('j', $revisionTimestamp) . ' ' . $monthNames[(int) date('n', $revisionTimestamp)] . ' ' . date('Y', $revisionTimestamp);
    }
  }
  $authNameFontSize = static function (string $name): string {
    $len = mb_strlen(trim($name), 'UTF-8');
    if ($len <= 25) {
      return '10.5pt';
    }
    $scaled = max(6.5, round(10.5 * (25 / $len), 2));
    return $scaled . 'pt';
  };
  ?>
  <div class="print-wrap">
    <div class="print-toolbar no-print">
      <a class="button button-outline" href="index.php?page=detail&amp;id=<?= e(rawurlencode($rps['id'])) ?>">←
        Kembali</a>
      <span>Status: <?= e(status_meta($rps['status'])[0]) ?></span>
      <?php if ($showPrintButton): ?><button class="button button-primary" type="button" onclick="window.print()">Cetak / simpan PDF</button><?php endif; ?>
    </div>
    <?php
    $printSigReadiness = check_rps_signature_readiness($rps);
    $expectedKeys = $rps['status'] === 'approved'
        ? ['penjaminanMutu', 'dosenPengembang', 'ketuaProdi']
        : ($rps['status'] === 'submitted' ? ['penjaminanMutu', 'dosenPengembang'] : []);
    $missingPrintSigs = [];
    foreach ($expectedKeys as $eKey) {
        if (empty($printSigReadiness[$eKey]['hasSignature'])) {
            $missingPrintSigs[] = $printSigReadiness[$eKey]['roleLabel'] . ' (' . ($printSigReadiness[$eKey]['name'] ?: '-') . ')';
        }
    }
    if ($missingPrintSigs):
    ?>
    <div class="print-toolbar no-print" style="background:#fff0f0; border:1px solid #efb0b0; color:#8e1c1c; justify-content:flex-start;">
      <span><strong>Peringatan Cetak:</strong> Tanda tangan digital belum tampil karena belum diunggah pada profil: <?= e(implode(', ', $missingPrintSigs)) ?>.</span>
    </div>
    <?php endif; ?>

    <section class="print-sheet print-portrait">
      <table class="print-identity">
        <colgroup>
          <col style="width:24%">
          <col style="width:35%">
          <col style="width:19%">
          <col style="width:22%">
        </colgroup>
        <tbody>
          <tr class="print-green">
            <td class="print-center print-middle print-logo-cell"><img src="public/logo-pnup.png" alt="Logo PNUP"></td>
            <td colspan="2" class="print-center print-bold print-institution">
              <p>POLITEKNIK NEGERI UJUNG PANDANG</p>
              <p>JURUSAN TEKNIK INFORMATIKA DAN KOMPUTER</p>
              <p>PROGRAM STUDI D4 TEKNIK MULTIMEDIA DAN JARINGAN</p>
            </td>
            <td class="print-bold"
              style="text-align:center !important; vertical-align:middle !important; padding:4px 6px !important;">
              KODE DOKUMEN
              <p class="print-code" style="font-size:9.5pt !important; margin-top:4px;"><?= e($rps['kode_dokumen']) ?></p>
            </td>
          </tr>
          <tr class="print-green">
            <td colspan="4" class="print-center print-bold" style="text-align:center !important;">RENCANA PEMBELAJARAN
              SEMESTER</td>
          </tr>
          <tr>
            <td colspan="4">1.&nbsp;&nbsp;Identitas Mata Kuliah</td>
          </tr>
          <?php foreach ([
            'Nama Mata Kuliah' => $identity['namaMK'] ?? '',
            'Kode Mata Kuliah' => $identity['kodeMK'] ?? '',
            'Rumpun Mata Kuliah' => $identity['rumpunMK'] ?? '',
            'Semester Ke-' => $identity['semester'] ?? '',
            'Tahun Akademik' => $identity['tahunAkademik'] ?? '',
            'Bobot SKS' => 'T=' . ($identity['bobotTeori'] ?? 0) . '; P =' . ($identity['bobotPraktik'] ?? 0),
            'Bentuk Pembelajaran' => $identity['bentukPembelajaran'] ?? '',
            'Metode Pembelajaran' => $identity['metodePembelajaran'] ?? '',
            'Strategi Pembelajaran' => $identity['strategiPembelajaran'] ?? '',
            'Modalitas' => $identity['modalitas'] ?? '',
          ] as $label => $value): ?>
            <tr>
              <td><?= e($label) ?></td>
              <td colspan="3" <?= $label === 'Tahun Akademik' ? ' class="print-year"' : '' ?>>
                <?= e($value !== '' ? $value : '-') ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <tr>
            <td>Tanggal Penyusunan</td>
            <td colspan="3">
              <p>Penetapan: <?= e($formattedDate) ?></p>
              <?php foreach ($revisionDates as $index => $revisionDate): ?>
                <p>Rev. <?= $index + 1 ?>: <?= e($revisionDate) ?></p>
              <?php endforeach; ?>
            </td>
          </tr>
          <?php $resolvedSignatures = resolve_rps_signatures($rps); ?>
          <tr class="print-auth-row">
            <td rowspan="3">Otorisasi</td>
            <td>Penjaminan Mutu<br>Unit Pengembangan dan Peningkatan Aktifitas Instruksional (P2AI) PNUP</td>
            <?php
            $pmName = (string) ($authorization['penjaminanMutu'] ?? '-');
            $pmSigUrl = $resolvedSignatures['penjaminanMutu'] ?? null;
            ?>
            <td colspan="2"><div class="print-auth-sign"><span class="print-auth-space"><?php if ($pmSigUrl): ?><img class="print-auth-signature" src="<?= e($pmSigUrl) ?>" alt="TTD Penjaminan Mutu"><?php endif; ?></span><span class="print-auth-name" style="font-size:<?= e($authNameFontSize($pmName)) ?>"><?= e($pmName !== '' ? $pmName : '-') ?></span></div></td>
          </tr>
          <tr class="print-auth-row">
            <td>Dosen Pengembang RPS</td>
            <?php
            $dpName = (string) ($authorization['dosenPengembang'] ?? '-');
            $dpSigUrl = $resolvedSignatures['dosenPengembang'] ?? null;
            ?>
            <td colspan="2"><div class="print-auth-sign"><span class="print-auth-space"><?php if ($dpSigUrl): ?><img class="print-auth-signature" src="<?= e($dpSigUrl) ?>" alt="TTD Dosen Pengembang"><?php endif; ?></span><span class="print-auth-name" style="font-size:<?= e($authNameFontSize($dpName)) ?>"><?= e($dpName !== '' ? $dpName : '-') ?></span></div></td>
          </tr>
          <tr class="print-auth-row">
            <td>Ketua Program Studi</td>
            <?php
            $kpName = (string) ($authorization['ketuaProdi'] ?? '-');
            $kpSigUrl = $resolvedSignatures['ketuaProdi'] ?? null;
            ?>
            <td colspan="2"><div class="print-auth-sign"><span class="print-auth-space"><?php if ($kpSigUrl): ?><img class="print-auth-signature" src="<?= e($kpSigUrl) ?>" alt="TTD Ketua Program Studi"><?php endif; ?></span><span class="print-auth-name" style="font-size:<?= e($authNameFontSize($kpName)) ?>"><?= e($kpName !== '' ? $kpName : '-') ?></span></div></td>
          </tr>
        </tbody>
      </table>
    </section>

    <section class="print-sheet print-portrait">
      <table class="print-description">
        <colgroup>
          <col style="width:21.3%">
          <col style="width:27.7%">
          <col style="width:51%">
        </colgroup>
        <tbody>
          <tr>
            <td colspan="3">Deskripsi Matakuliah</td>
          </tr>
          <tr>
            <td>Deskripsi Singkat Matakuliah</td>
            <td colspan="2" class="print-justify"><?= $printLines($content['deskripsi']['singkat'] ?? '') ?></td>
          </tr>
          <?php foreach (['cpl' => 'Capaian Pembelajaran Lulusan (CPL) yang mengait ke MK', 'ikCpl' => 'Indikator CPL (IK-CPL)'] as $key => $label): ?>
            <tr>
              <td><?= e($label) ?></td>
              <td colspan="2" class="print-justify">
                <?php if (empty($content[$key])): ?>
                  <p>-</p><?php else:
                  foreach ($content[$key] as $item):
                    if (is_array($item)):
                      $rawCode = trim((string) ($item['kode'] ?? ''));
                      $prefix = $key === 'cpl' ? 'CPL ' : 'IK-CPL ';
                      $displayCode = $rawCode !== '' ? (ctype_digit($rawCode) ? $prefix . $rawCode : $rawCode) : '';
                      $relatedCpl = trim((string) ($item['cplKode'] ?? ''));
                      if ($key === 'ikCpl' && $relatedCpl !== '') {
                        $displayCode .= ' (CPL ' . $relatedCpl . ')';
                      }
                      ?>
                      <p><?= e($displayCode) ?><?= $displayCode !== '' ? ': ' : '' ?><?= e($item['deskripsi'] ?? '') ?>
                      </p><?php endif; endforeach; endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <tr>
            <td colspan="2" class="print-center print-bold">Capaian Pembelajaran Mata Kuliah (CPMK)</td>
            <td class="print-center print-bold">Sub-Capaian Pembelajaran Mata Kuliah (Sub-CPMK)</td>
          </tr>
          <tr>
            <td colspan="2"><?php if (empty($content['tujuan'])): ?>
                <p>-</p><?php else:
              foreach ($content['tujuan'] as $item):
                if (is_array($item)):
                  $tbCode = trim((string) ($item['kode'] ?? ''));
                  $tbNormalized = preg_replace('/\A(?:TB|CPMK)\s*/iu', '', $tbCode);
                  $tbLabel = $tbCode !== '' ? (ctype_digit((string) $tbNormalized) && $tbNormalized !== '' ? 'CPMK ' . $tbNormalized : $tbCode) . ':' : '';
                  ?>
                    <div class="print-item">
                      <p><?= e($tbLabel) ?></p>
                      <p class="print-justify"><?= $printLines($item['deskripsi'] ?? '') ?></p>
                    </div><?php endif; endforeach; endif; ?>
            </td>
            <td><?php if (empty($content['kad'])): ?>
                <p>-</p><?php else:
              foreach ($content['kad'] as $item):
                if (is_array($item)):
                  $kadItemCode = trim((string) ($item['kode'] ?? ''));
                  $kadNormalized = preg_replace('/\A(?:KAD|Sub-?CPMK)\s*/iu', '', $kadItemCode);
                  $kadItemLabel = $kadItemCode !== '' ? (ctype_digit((string) $kadNormalized) && $kadNormalized !== '' ? 'Sub-CPMK ' . $kadNormalized : $kadItemCode) . ':' : '';
                  ?>
                    <div class="print-item">
                      <p><?= e($kadItemLabel) ?></p>
                      <p class="print-justify"><?= $printLines($item['deskripsi'] ?? '') ?></p>
                    </div><?php endif; endforeach; endif; ?>
            </td>
          </tr>
          <tr>
            <td colspan="3" class="print-bold">Pokok Bahasan (Materi Pembelajaran):</td>
          </tr>
          <tr>
            <td colspan="3" class="print-no-padding">
              <?php if (empty($content['pokokBahasan'])): ?>
                <div class="print-cell-padding">-</div><?php else: ?>
                <div class="print-topic-list"><?php foreach ($content['pokokBahasan'] as $item):
                  if (is_array($item)): ?>
                      <div><?= e(trim((string) ($item['kode'] ?? '')) !== '' ? 'MP ' . $item['kode'] . ':' : '') ?></div>
                      <div><?= e($item['nama'] ?? '') ?></div><?php endif; endforeach; ?>
                </div>
              <?php endif; ?>
            </td>
          </tr>
          <tr class="print-no-break">
            <td class="print-bold">Penilaian</td>
            <td colspan="2" class="print-no-padding">
              <?php if (!$assessments): ?>
                <div class="print-cell-padding">-</div><?php else: ?>
                <table class="print-nested-assessment">
                  <colgroup>
                    <col style="width:18%"><?php foreach ($assessments as $_assessment): ?>
                      <col><?php endforeach; ?>
                  </colgroup>
                  <tbody>
                    <tr>
                      <td class="print-bold">Sub-CPMK</td><?php foreach ($assessments as $assessment): ?>
                        <td><?= e($assessmentCode('Sub-CPMK', preg_replace('/\A(?:KAD|Sub-?CPMK)\s*/iu', '', (string) ($assessment['kad'] ?? '')))) ?></td><?php endforeach; ?>
                    </tr>
                    <tr>
                      <td class="print-bold">Bobot (%)</td><?php foreach ($assessments as $assessment): ?>
                        <td><?= e($assessment['bobot'] ?? '') ?></td><?php endforeach; ?>
                    </tr>
                    <tr>
                      <td class="print-bold">Bentuk Asesmen</td><?php foreach ($assessments as $assessment): ?>
                        <td><?= $printLines($assessment['bentuk'] ?? '') ?></td><?php endforeach; ?>
                    </tr>
                    <tr>
                      <td class="print-bold">CPL</td><?php foreach ($assessments as $assessment): ?>
                        <td><?= e($assessmentCode('CPL', preg_replace('/\ACPL\s*/iu', '', (string) ($assessment['cpl'] ?? '')))) ?></td><?php endforeach; ?>
                    </tr>
                  </tbody>
                </table>
              <?php endif; ?>
            </td>
          </tr>
          <tr>
            <td rowspan="2">Referensi Pustaka</td>
            <td colspan="2">
              <p class="print-bold print-underline">Utama</p>
              <?php if (empty($content['referensiUtama'])): ?>
                <p>-</p><?php else: ?>
                <div class="reference-list">
                  <?php foreach ($content['referensiUtama'] as $item):
                    if (is_array($item) && trim((string) ($item['teks'] ?? '')) !== ''): ?>
                      <p><?= $printLines($item['teks']) ?></p><?php endif; endforeach; ?>
                </div><?php endif; ?>
            </td>
          </tr>
          <tr>
            <td colspan="2">
              <p class="print-bold print-underline">Pendukung</p>
              <?php if (empty($content['referensiPendukung'])): ?>
                <p>-</p><?php else: ?>
                <div class="reference-list">
                  <?php foreach ($content['referensiPendukung'] as $item):
                    if (is_array($item) && trim((string) ($item['teks'] ?? '')) !== ''): ?>
                      <p><?= $printLines($item['teks']) ?></p><?php endif; endforeach; ?>
                </div><?php endif; ?>
            </td>
          </tr>
          <tr>
            <td>Dosen Pengampu</td>
            <td colspan="2"><?php if (!$teamNames): ?>
                <p>-</p><?php else:
              foreach ($teamNames as $name): ?>
                  <p><?= e($name) ?></p><?php endforeach; endif; ?>
            </td>
          </tr>
          <tr>
            <td>Mata Kuliah Prasyarat</td>
            <td colspan="2"><?= e($content['prasyarat'] ?? '-') ?></td>
          </tr>
        </tbody>
      </table>
    </section>

    <section class="print-sheet print-landscape">
      <div class="print-session-title">2.&nbsp;&nbsp;Rincian Tiap Sesi Pertemuan</div>
      <table class="print-session-table">
        <colgroup><?php foreach (['4.5%', '11%', '11%', '13%', '9.5%', '11%', '19%', '13%', '8%'] as $width): ?>
            <col style="width:<?= e($width) ?>"><?php endforeach; ?>
        </colgroup>
        <thead>
          <tr class="print-green">
            <th rowspan="2">Mg Ke-</th>
            <th rowspan="2">Sub-CPMK</th>
            <th rowspan="2">Pokok Bahasan (Materi Pembelajaran)<br><span class="print-blue">[Pustaka]</span></th>
            <th rowspan="2">Modalitas, Bentuk, Strategi, Metode, Media dan Sumber Belajar</th>
            <th>Durasi Waktu</th>
            <th rowspan="2">Pengalaman Belajar Mahasiswa</th>
            <th rowspan="2">Kriteria dan Bentuk Penilaian</th>
            <th rowspan="2">Indikator Penilaian</th>
            <th rowspan="2">Bobot Penilaian (%)</th>
          </tr>
          <tr class="print-green">
            <th>Luring (menit)<br>Daring (menit)</th>
          </tr>
          <tr class="print-green print-column-numbers"><?php foreach (range(1, 9) as $column): ?>
              <th>(<?= $column ?>)</th><?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
          <?php if (!$sessions): ?>
            <tr>
              <td colspan="9" class="print-center">Belum ada rincian sesi.</td>
            </tr>
          <?php else:
            foreach ($sessions as $index => $session):
              $topicValue = trim((string) ($session['pokokBahasan'] ?? ''));
              $topic = $topics[mb_strtolower($topicValue, 'UTF-8')] ?? null;
              $topicName = is_array($topic) ? (string) ($topic['nama'] ?? $topicValue) : $topicValue;
              $kadCode = trim((string) ($session['kad'] ?? ''));
              $kadText = $kadByCode[mb_strtolower($kadCode, 'UTF-8')] ?? $kadCode;
              $learningRows = $effectiveModality($session, $content);
              $indicators = array_values(array_filter(array_map(
                static fn(string $line): string => trim((string) preg_replace('/^Ketuntasan\s*:\s*/iu', '', trim($line))),
                $lines($session['indikator'] ?? '')
              ), static fn(string $line): bool => $line !== ''));
              $criteriaLines = $lines($session['kriteria'] ?? '');
              ?>
              <tr>
                <td class="print-center print-bold"><?= e($session['minggu'] ?? '') ?></td>
                <td class="print-justify"><?= e($kadText !== '' ? $kadText : '-') ?></td>
                <td>
                  <p><span
                      class="print-blue print-bold">Materi <?= $index + 1 ?>:</span><br><?= e($topicName !== '' ? $topicName : '-') ?>
                  </p><?php if (!empty($session['pustaka'])): ?>
                    <p><i>(Sumber: <?= e($session['pustaka']) ?>)</i></p><?php endif; ?>
                </td>
                <td><?php foreach ($learningRows as $label => $value): ?>
                    <p><span class="print-blue print-bold"><?= e($label) ?>:</span><br><?= $printLines($value) ?></p>
                  <?php endforeach; ?>
                </td>
                <td class="print-center">
                  <?php $durationRows = ['Luring (offline)' => $session['durasiLuring'] ?? '', 'Daring (online)' => $session['durasiDaring'] ?? ''];
                  $hasDuration = false;
                  foreach ($durationRows as $label => $value):
                    if (trim((string) $value) !== ''):
                      $hasDuration = true; ?>
                      <p><span class="print-blue print-bold"><?= e($label) ?></span><br><span class="print-black"><?= $printLines($value) ?></span></p>
                    <?php endif; endforeach;
                  if (!$hasDuration): ?>
                    <p>-</p><?php endif; ?>
                </td>
                <td class="print-justify">
                  <p class="print-blue print-bold">Pengalaman Belajar Mahasiswa:</p>
                  <div class="print-black"><?= trim((string) ($session['pengalaman'] ?? '')) !== '' ? $printLines($session['pengalaman']) : '-' ?></div>
                </td>
                <td class="print-justify"><?php
                  $hasStructuredCriteria = trim((string) ($session['kriteriaUnjukKerja'] ?? '')) !== ''
                    || trim((string) ($session['kriteriaTugas'] ?? '')) !== ''
                    || trim((string) ($session['bentukPenilaian'] ?? '')) !== '';
                  if (!$criteriaLines && !$hasStructuredCriteria): ?>
                    <p>-</p>
                  <?php else: ?>
                    <p class="print-blue print-bold">Kriteria:</p>
                    <?php if ($criteriaLines):
                  foreach ($criteriaLines as $line):
                    $labelMatch = [];
                    if (preg_match('/^(Kriteria|Bentuk|Ketuntasan)\s*:\s*(.*)$/iu', trim($line), $labelMatch)): ?>
                        <p><span
                            class="print-blue print-bold"><?= e($labelMatch[1]) ?>:</span><?= $labelMatch[2] !== '' ? ' ' . $printCriteriaText($labelMatch[2]) : '' ?>
                        </p><?php else: ?>
                        <p><?= $printCriteriaText($line) ?></p><?php endif; endforeach; endif; ?>
                  <?php foreach ([
                    ['Kriteria unjuk kerja', $session['kriteriaUnjukKerja'] ?? '', $session['bobotKriteriaUnjukKerja'] ?? ''],
                    ['Kriteria tugas', $session['kriteriaTugas'] ?? '', $session['bobotKriteriaTugas'] ?? ''],
                    ['Bentuk', $session['bentukPenilaian'] ?? '', ''],
                  ] as [$label, $value, $weight]): if (trim((string) $value) !== ''): ?>
                    <p class="print-blue print-bold"><?= e($label) ?><?php if ($weight !== ''): ?> (<span class="print-red"><?= e($weight) ?></span>)<?php else: ?>:<?php endif; ?></p>
                    <div class="print-black"><?= $printCriteriaLines($value) ?></div>
                  <?php endif; endforeach; ?>
                  <?php endif; ?>
                </td>
                <td class="print-justify">
                  <p class="print-blue print-bold">Ketuntasan:</p><?php if (!$indicators): ?>
                    <p>-</p><?php else: ?>
                    <div><?= $printLines($session['indikator'] ?? '') ?></div><?php endif; ?>
                </td>
                <td class="print-center print-bold print-red"><?= e($session['bobot'] ?? '') ?></td>
              </tr>
            <?php endforeach; endif; ?>
        </tbody>
      </table>
    </section>
  </div>
  <script>
  (() => {
    const fitAuthNames = () => {
      document.querySelectorAll('.print-auth-name').forEach((el) => {
        const parent = el.parentElement;
        if (!parent) return;
        let sizePt = 10.5;
        el.style.fontSize = sizePt + 'pt';
        const maxWidth = parent.clientWidth;
        if (maxWidth <= 0) return;
        while (el.scrollWidth > maxWidth && sizePt > 6.0) {
          sizePt = Math.round((sizePt - 0.25) * 100) / 100;
          el.style.fontSize = sizePt + 'pt';
        }
      });
    };
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fitAuthNames);
    } else {
      fitAuthNames();
    }
    window.addEventListener('resize', fitAuthNames);
    window.addEventListener('beforeprint', fitAuthNames);
  })();
  </script>
  <?php
}