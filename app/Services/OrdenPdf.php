<?php

namespace App\Services;

use Dompdf\Adapter\CPDF;
use Dompdf\Dompdf;

final class OrdenPdf
{
    private CPDF $pdf;
    private string $regular;
    private string $bold;
    private int $page = 0;
    private float $y = 0;
    private string $id;
    private const INK = [0.075,0.18,0.23];
    private const GREEN = [0.09,0.40,0.42];
    private const MUTED = [0.28,0.37,0.42];
    private const LINE = [0.81,0.87,0.88];
    private const PALE = [0.91,0.96,0.96];
    private const END = 770;

    public function generar(object $order, iterable $items, object $invoice, string $logo): array
    {
        $doc = new Dompdf();
        $this->pdf = new CPDF('a4','portrait',$doc);
        $this->regular = $doc->getFontMetrics()->getFont('DejaVu Sans','normal');
        $this->bold = $doc->getFontMetrics()->getFont('DejaVu Sans','bold');
        $this->id = '#'.$order->id;
        $this->page = 0;
        $this->pageStart();
        $img = is_readable($logo) ? @getimagesize($logo) : false;
        if ($img && $img[2] === IMAGETYPE_JPEG && min($img[0],$img[1])>0) {
            $scale = min(108/$img[0],90/$img[1]);
            $this->pdf->image($logo,25,11,$img[0]*$scale,$img[1]*$scale);
        } else {
            $this->label(36,42,'TEX TEC',19,true,self::GREEN);
        }
        $this->label(160,29,'Orden de compra',23,true,self::INK,399);
        $this->label(160,65,'N.º '.$order->id.'     /     '.$order->fecha_orden,10,true,self::GREEN,399);
        $this->pdf->line(36,110,559,110,self::LINE,0.7);
        $this->y = 125;
        $this->fields([['EMPRESA',$order->nombre_empresa,302],['TELÉFONO',$order->telefono_encargado,113],['PROFORMA',$order->proforma,108]]);
        $this->fields([['PEDIDO',$order->titulo,302],['VENDEDOR',$order->cajero,113],['ESTADO',$order->estado,108]]);
        $this->y += 8;
        $this->tableHeader();
        $count = 0;
        $last = is_countable($items) ? count($items) : null;
        foreach ($items as $item) {
            ++$count;
            $lines = [];
            foreach ($this->wrap((string)($item->nombre_producto ?? ''),232,true,10) as $t) $lines[]=[$t,true];
            $description = trim((string)($item->descripcion ?? ''));
            if ($description !== '') {
                foreach (preg_split('/\R/u',$description) as $part) {
                    foreach ($this->wrap($part,232,false,9) as $t) $lines[]=[$t,false];
                }
            }
            $length = count($lines);
            $need = 18 + 14*$length + ($count===$last ? 139 : 0);
            if ($count>1 && $need<=676 && $this->y+$need>self::END) $this->pageStart(true);
            for ($i=0; $i<$length; $i+=$take) {
                $room = (int)floor((self::END-$this->y-18)/14);
                if ($room<1) {
                    $this->pageStart(true);
                    $room = (int)floor((self::END-$this->y-18)/14);
                }
                $take = min($room,$length-$i);
                $y = $this->y+8;
                $this->label(46,$y,(string)$count,9,true,self::GREEN);
                if (!$i) {
                    $this->label(307,$y,(string)($item->cantidad??''),9,false,self::INK,40);
                    $this->label(354,$y,self::money($item->precio_unitario),9,false,self::INK,90);
                    $this->label(450,$y,self::money($item->subtotal),9,true,self::INK,99);
                }
                for ($j=0;$j<$take;++$j) {
                    [$t,$strong] = $lines[$i+$j];
                    $this->label(76,$y+14*$j,$t,$strong?10:9,$strong,$strong?self::INK:self::MUTED);
                }
                $this->y += 18+14*$take;
                $this->pdf->line(36,$this->y,559,$this->y,self::LINE,0.55);
            }
        }
        if (!$count) {
            $this->label(46,$this->y+9,'Sin productos registrados.',10);
            $this->y+=34;
        }
        if ($this->y+139>self::END) $this->pageStart();
        $y=$this->y+20;
        $this->label(36,$y,'Gracias por su preferencia.',11,true,self::GREEN);
        $this->label(36,$y+21,'Montos en colones costarricenses (CRC).',8.5,false,self::MUTED);
        foreach (['Subtotal'=>$invoice->subtotal,'IVA 13%'=>$invoice->iva,'Total'=>$invoice->monto] as $name=>$amount) {
            $this->label(306,$y,$name,10,$name==='Total');
            $this->label(406,$y,self::money($amount),10,$name==='Total',self::INK,143);
            $y+=23;
        }
        $this->pdf->filled_rectangle(294,$y+2,265,38,self::PALE);
        $this->label(306,$y+14,'Saldo pendiente',10,true,self::GREEN);
        $this->label(407,$y+10,self::money($invoice->saldo_restante),14,true,self::GREEN,142);
        $this->pdf->page_script(function($p,$n){
            $this->pdf->line(36,788,559,788,self::LINE,0.6);
            $this->label(36,798,'TEX TEC   /   UNIFORMES',8,true,self::GREEN);
            $this->label(230,798,"Orden $this->id      ·      Página $p de $n",8,false,self::MUTED,329);
        });
        return ['pdf'=>$this->pdf->output(),'filas'=>$count,'paginas'=>$this->page];
    }

    private function pageStart(bool $table=false): void
    {
        if ($this->page++) $this->pdf->new_page();
        $this->pdf->filled_rectangle(0,0,596,5,self::GREEN);
        $this->y=64;
        if ($this->page>1) {
            $this->label(36,28,'TEX TEC   /   UNIFORMES',10,true,self::GREEN);
            $this->label(210,25,'Orden de compra '.$this->id,13,true,self::INK,349);
        }
        if ($table) $this->tableHeader();
    }

    private function fields(array $fields): void
    {
        $x=36;
        $columns=[];
        foreach ($fields as [$name,$value,$width]) {
            $columns[]=[$x,$name,$this->wrap(trim((string)$value) === '' ? '—' : (string)$value,$width-12,true,10)];
            $x+=$width;
        }
        $offset=0;
        $length=max(array_map(fn($col)=>count($col[2]),$columns));
        while ($offset<$length) {
            if ($this->y+41>self::END) $this->pageStart();
            $take=min($length-$offset,(int)floor((self::END-$this->y-27)/14));
            foreach ($columns as [$x,$name,$lines]) {
                if (!isset($lines[$offset])) continue;
                $this->label($x,$this->y,$name,8,true,self::GREEN);
                foreach (array_slice($lines,$offset,$take) as $j=>$line) {
                    $this->label($x,$this->y+14+14*$j,$line,10,true);
                }
            }
            $this->y+=27+14*$take;
            $offset+=$take;
        }
    }

    private function tableHeader(): void
    {
        if ($this->y+76>self::END) $this->pageStart();
        $this->pdf->filled_rectangle(36,$this->y,523,29,self::INK);
        foreach ([[46,'N.º',0],[76,'PRODUCTO Y DESCRIPCIÓN',0],[307,'CANT.',40],[354,'P. UNITARIO',90],[450,'SUBTOTAL',99]] as [$x,$title,$w]) {
            $this->label($x,$this->y+8,$title,8,true,[1,1,1],$w);
        }
        $this->y+=29;
    }

    private static function money($n): string
    {
        return '₡'.number_format($n ?? 0,2,',','.');
    }

    private function label($x,$y,$text,$size,$bold=false,$color=self::INK,$right=0): void
    {
        $font=$bold?$this->bold:$this->regular;
        if ($right) $size=min($size,$size*$right/max(1,$this->pdf->get_text_width($text,$font,$size)));
        if ($right) $x+=max(0,$right-$this->pdf->get_text_width($text,$font,$size));
        $this->pdf->text($x,$y,$text,$font,$size,$color);
    }

    private function wrap(string $value, int $width, bool $bold, int $size): array
    {
        $font=$bold?$this->bold:$this->regular;
        $fits=fn($s)=>$this->pdf->get_text_width($s,$font,$size)<=$width;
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
