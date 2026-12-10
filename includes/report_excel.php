<?php

require_once __DIR__.'/payment_balance.php';

// Use the same report snapshot as the on-screen cards, charts and tables.
function reportExcelSheets(array $report, DateTimeImmutable $start, DateTimeImmutable $end): array {
    $received=$report['totals']['received'];
    $refunded=$report['totals']['refunded'];
    $summary=[
        ['Metric','Value','Notes'],
        ['Hotel','Bella Vista Hotel & Events Place','Classroom simulation only'],
        ['Period start (PHT)',$start->format('Y-m-d'),'Inclusive'],
        ['Period end (PHT)',$end->modify('-1 day')->format('Y-m-d'),'Inclusive'],
        ['Generated (PHT)',(new DateTimeImmutable('now',new DateTimeZone('Asia/Manila')))->format('Y-m-d H:i:s')],
        ['Reservations created',array_sum(array_column($report['bookings'],'total')),'By booking creation date'],
        ['Scheduled occupancy (%)',$report['capacity']?round(100*$report['occupied']/$report['capacity'],1):'N/A','Based on current inventory'],
        ['Reserved room-nights',$report['occupied']],
        ['Capacity room-nights',$report['capacity']],
        ['Current inventory',$report['inventory']],
        ['Currently occupied rooms',$report['currently_occupied'],'Independent of date filter; includes demo stays'],
        ['Approved cancellations',array_sum(array_column($report['cancellations'],'total')),'By cancellation approval date'],
        ['Verified simulated receipts (PHP)',$received/100,'By recorded payment date'],
        ['Simulated refunds (PHP)',$refunded/100,'By recorded payment date'],
        ['Net simulated receipts (PHP)',($received-$refunded)/100],
        ['Undated verified transactions',$report['undated_payments'],'Excluded from date-filtered financial totals'],
    ];
    $bookings=[['Status','Reservations']];
    foreach ($report['bookings'] as $row) $bookings[]=[$row['status'],(int)$row['total']];
    $occupancy=[['Night','Reserved rooms','Inventory','Occupancy (%)']];
    foreach ($report['daily'] as $date=>$count) $occupancy[]=[$date,$count,$report['inventory'],$report['inventory']?round(100*$count/$report['inventory'],1):'N/A'];
    $transactions=[['Payment date','Received (PHP)','Refunded (PHP)','Net (PHP)']];
    foreach ($report['payment_daily'] as $date=>$row) $transactions[]=[$date,$row['received']/100,$row['refunded']/100,($row['received']-$row['refunded'])/100];
    $methods=[['Method','Received (PHP)','Refunded (PHP)','Net (PHP)']];
    foreach ($report['payments'] as $row) $methods[]=[$row['method'],$row['received']/100,$row['refunded']/100,($row['received']-$row['refunded'])/100];
    $cancellations=[['Origin','Count','Approved refund (PHP)','Retained (PHP)','Outstanding (PHP)']];
    foreach ($report['cancellations'] as $row) $cancellations[]=[$row['origin'],(int)$row['total'],paymentAmountCents($row['approved'])/100,paymentAmountCents($row['retained'])/100,paymentAmountCents($row['due'])/100];
    $summary[]=['Refund obligations','', 'Outstanding includes payouts after the selected period.'];
    return ['Summary'=>$summary,'Reservation statuses'=>$bookings,'Occupancy by night'=>$occupancy,'Daily transactions'=>$transactions,'Payments by method'=>$methods,'Cancellations and refunds'=>$cancellations];
}

function reportExcelXml(string $value): string {
    $value=preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u','',$value)??'';
    return htmlspecialchars($value,ENT_XML1|ENT_QUOTES,'UTF-8');
}

function reportExcelWorksheet(array $rows, string $name): string {
    $xml='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
    $xml.='<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
    $xml.='<cols>';
    foreach ($rows[0] as $column=>$header) {
        $width=$name==='Summary'?([36,34,70][$column]):max(20,strlen($header)+4);
        $index=$column+1;$xml.='<col min="'.$index.'" max="'.$index.'" width="'.$width.'" customWidth="1"/>';
    }
    $xml.='</cols><sheetData>';
    foreach ($rows as $index=>$row) {
        $number=$index+1;$xml.='<row r="'.$number.'">';
        foreach ($row as $column=>$value) {
            $cell=chr(65+$column).$number;
            $style=$index===0?' s="1"':'';
            if (is_int($value)||is_float($value)) {
                $money=str_contains($rows[0][$column],'(PHP)')||($name==='Summary'&&$column===1&&str_contains($row[0],'(PHP)'));
                if ($money) $style=' s="2"';
                $xml.='<c r="'.$cell.'"'.$style.'><v>'.reportExcelXml((string)$value).'</v></c>';
            } else {
                // Inline strings keep all names and labels as literal spreadsheet text.
                $xml.='<c r="'.$cell.'"'.$style.' t="inlineStr"><is><t xml:space="preserve">'.reportExcelXml((string)$value).'</t></is></c>';
            }
        }
        $xml.='</row>';
    }
    $xml.='</sheetData>';
    if ($name!=='Summary') $xml.='<autoFilter ref="A1:'.chr(64+count($rows[0])).count($rows).'"/>';
    return $xml.'</worksheet>';
}

// Small, dependency-free XLSX writer for the fixed report tables.
function createReportExcel(array $sheets): string {
    if (!class_exists('ZipArchive')) throw new RuntimeException('Excel export requires the PHP zip extension. Contact the system administrator.');
    $path=tempnam(sys_get_temp_dir(),'bella-report-');
    if ($path===false) throw new RuntimeException('Unable to prepare the Excel report.');
    $zip=new ZipArchive();
    try {
        if ($zip->open($path,ZipArchive::OVERWRITE)!==true) throw new RuntimeException('Unable to create the Excel report.');
        $add=static function(string $file,string $contents)use($zip):void {
            if (!$zip->addFromString($file,$contents)) throw new RuntimeException('Unable to write the Excel report.');
        };
        $types='<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        $relationships='<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        $workbook='<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><bookViews><workbookView/></bookViews><sheets>';
        $officeRel='http://schemas.openxmlformats.org/officeDocument/2006/relationships/';
        $add('_rels/.rels',$relationships.'<Relationship Id="rId1" Type="'.$officeRel.'officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $i=0;
        foreach ($sheets as $name=>$rows) {
            $i++;$sheet='worksheets/sheet'.$i.'.xml';
            $add('xl/'.$sheet,reportExcelWorksheet($rows,$name));
            $types.='<Override PartName="/xl/'.$sheet.'" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $relationships.='<Relationship Id="rId'.$i.'" Type="'.$officeRel.'worksheet" Target="'.$sheet.'"/>';
            $workbook.='<sheet name="'.reportExcelXml($name).'" sheetId="'.$i.'" r:id="rId'.$i.'"/>';
        }
        $add('[Content_Types].xml',$types.'</Types>');
        $add('xl/workbook.xml',$workbook.'</sheets></workbook>');
        $add('xl/_rels/workbook.xml.rels',$relationships.'<Relationship Id="rId'.($i+1).'" Type="'.$officeRel.'styles" Target="styles.xml"/></Relationships>');
        $add('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF353E2B"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
        if (!$zip->close()) throw new RuntimeException('Unable to finish the Excel report.');
        return $path;
    } catch (Throwable $e) {
        if ($zip->status===ZipArchive::ER_OK) { try { $zip->close(); } catch (Throwable) {} }
        if (is_file($path)) unlink($path);
        throw $e;
    }
}
