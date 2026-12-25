<?php

namespace App\Services;

use Dompdf\Dompdf;

final class EstiloPdfTextec
{
    public static function cargar(Dompdf $doc, string $html): void
    {
        $css = <<<'HTML'
<style>
@page { margin: 32pt 28pt 42pt; }
body { color:#14293f; font-family:Helvetica, sans-serif; font-size:10pt; background:white; }
h1,h2,h3,h4 { color:#056466; line-height:1.2; }
h1,h2 { border-bottom:2pt solid #056466; padding-bottom:6pt; }
table { border-collapse:collapse; width:100%; }
thead { display:table-header-group; }
table th, table thead td { background-color:#056466 !important; color:#fff !important; font-weight:bold; font-size:8pt; padding:5pt 4pt; border:0.4pt solid #257777; }
table tbody td { color:#14293f; font-size:8.5pt; padding:4pt; border:0.4pt solid #dbe5e4; }
table tbody tr:nth-child(even) td { background-color:#f1f7f6; }
table tfoot td { background-color:#e2f1ee; font-weight:bold; color:#054e50; }
</style>
HTML;
        $pos = stripos($html, '</head>');
        $doc->loadHtml($pos === false ? $css.$html : substr_replace($html,$css,$pos,0), 'UTF-8');
    }

    public static function pie(Dompdf $doc): void
    {
        $canvas = $doc->getCanvas();
        $font = $doc->getFontMetrics()->getFont('Helvetica', 'normal');
        $canvas->page_script(static function($page,$pages,$pdf) use ($font) {
            $x = $pdf->get_width()-28;
            $y = $pdf->get_height()-30;
            $color = [0.02,0.39,0.40];
            $pdf->line(28,$y,$x,$y,$color,0.8);
            $pdf->text(28,$y+6,'TEXTEC',$font,8,$color);
            $pdf->text($x-83,$y+6,"Página $page de $pages",$font,8,$color);
        });
    }
}
