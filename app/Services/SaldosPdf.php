<?php

namespace App\Services;

use Dompdf\Adapter\CPDF;
use Dompdf\Dompdf;

final class SaldosPdf
{
    private CPDF $pdf;
    private string $regular;
    private string $bold;
    private int $page = 0;
    private float $y = 0;
    private const INK = [0.08, 0.16, 0.27];
    private const TEAL = [0.02, 0.39, 0.40];
    private const WHITE = [1, 1, 1];
    private const WIDTHS = [42, 205, 180, 115, 115, 125];
    private const HEAD = ['ID', 'Título', 'Empresa', 'Monto total', 'Saldo pendiente', 'Fecha'];

    public function generar(iterable $rows, string $fecha, ?string $logo = null): array
    {
        $doc = new Dompdf();
        $this->pdf = new CPDF('a4', 'landscape', $doc);
        $this->regular = $doc->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $this->bold = $doc->getFontMetrics()->getFont('DejaVu Sans', 'bold');
        $this->page = 0;
        $this->header($fecha, $logo);
        $count = 0;
        $total = 0;
        foreach ($rows as $row) {
            ++$count;
            $total += $row->saldo_restante;
            $values = [(string)$count, (string)$row->titulo, (string)$row->nombre_empresa,
                self::money($row->monto), self::money($row->saldo_restante), (string)$row->created_at];
            $cells = [];
            foreach ($values as $i => $value) {
                $cells[] = $this->wrap($value, self::WIDTHS[$i] - 12, $i === 4);
            }
            $lines = max(array_map('count', $cells));
            if ($lines <= 34 && $this->y + 8 + $lines * 13 > 555) {
                $this->header($fecha, $logo);
            }
            for ($start = 0; $start < $lines; $start += $take) {
                $room = (int)floor((555 - $this->y - 8) / 13);
                if ($room < 1) {
                    $this->header($fecha, $logo);
                    $room = (int)floor((555 - $this->y - 8) / 13);
                }
                $take = min($lines - $start, $room);
                $height = 8 + 13 * $take;
                if ($count % 2 === 0) {
                    $this->pdf->filled_rectangle(30, $this->y, 782, $height, [0.945,0.967,0.975]);
                }
                $x = 30;
                foreach ($cells as $i=>$cell) {
                    foreach (array_slice($cell, $start, $take) as $j=>$text) {
                        $this->label($x+6, $this->y+4+13*$j, $text, 9, $i===4,
                            $i===4 ? self::TEAL : self::INK, in_array($i,[3,4],true) ? self::WIDTHS[$i]-12 : 0);
                    }
                    $x += self::WIDTHS[$i];
                }
                $this->y += $height;
                $this->pdf->line(30,$this->y,812,$this->y,[0.85,0.89,0.91],0.45);
            }
        }
        if (!$count) $this->label(36,125,'No hay saldos pendientes.',10);
        $this->pdf->page_script(function ($number,$pages) use ($total,$count) {
            $this->label(536,39,self::money($total),14,true,self::TEAL,276);
            $this->label(30,563,'Registros: '.number_format($count,0,',','.').'   /   Reporte generado automáticamente',8);
            $this->label(655,563,"Página $number de $pages",8,true,self::INK,157);
        });
        return ['pdf'=>$this->pdf->output(), 'filas'=>$count, 'paginas'=>$this->page, 'total'=>$total];
    }

    private static function money($n): string
    {
        return '¢'.number_format($n ?? 0,2,',','.');
    }

    private function header(string $fecha, ?string $logo): void
    {
        if ($this->page++) $this->pdf->new_page();
        $x=30;
        if ($logo && is_file($logo) && is_readable($logo)) {
            $img=@getimagesize($logo);
            if ($img && $img[2]===IMAGETYPE_JPEG && $img[0]>0 && $img[1]>0) {
                $scale=min(85/$img[0],42/$img[1]);
                $this->pdf->image($logo,30,22,$img[0]*$scale,$img[1]*$scale);
                $x=128;
            }
        }
        $this->label($x,19,'Reporte de saldos pendientes',17,true);
        $this->label($x,47,'Fecha: '.$fecha,9);
        $this->label(536,22,'TOTAL DE SALDO PENDIENTE',8,true,self::TEAL,276);
        $this->pdf->filled_rectangle(30,76,782,25,self::INK);
        $x=30;
        foreach(self::HEAD as $i=>$title){
            $this->label($x+6,82,$title,8.5,true,self::WHITE,in_array($i,[3,4],true)?self::WIDTHS[$i]-12:0);
            $x+=self::WIDTHS[$i];
        }
        $this->y=101;
    }

    private function label($x,$y,$text,$size,$bold=false,$color=self::INK,$right=0): void
    {
        $font=$bold?$this->bold:$this->regular;
        if ($right) $x+=max(0,$right-$this->pdf->get_text_width($text,$font,$size));
        $this->pdf->text($x,$y,$text,$font,$size,$color);
    }

    private function wrap(string $value, int $width, bool $bold): array
    {
        $font=$bold?$this->bold:$this->regular;
        $fits=fn($s)=>$this->pdf->get_text_width($s,$font,9)<=$width;
        $value=trim(preg_replace('/\\s+/u',' ',$value) ?? $value);
        if (strlen($value)<120 && $fits($value)) return [$value];
        $out=[]; $line='';
        foreach(explode(' ',$value) as $word){
            $candidate=$line===''?$word:$line.' '.$word;
            if(strlen($candidate)<180 && $fits($candidate)){ $line=$candidate; continue; }
            if($line!=='') $out[]=$line;
            $line='';
            foreach(mb_str_split($word,1,'UTF-8') as $char){
                if($line!=='' && !$fits($line.$char)){ $out[]=$line; $line=''; }
                $line.=$char;
            }
        }
        $out[]=$line;
        return $out;
    }
}
