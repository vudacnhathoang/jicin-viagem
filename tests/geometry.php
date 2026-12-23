<?php

declare(strict_types=1);

use App\Services\GeometryParser;

require __DIR__ . '/../vendor/autoload.php';

$xml = <<<'XML'
<pai:Geometrie xmlns:pai="urn:cz:isvs:ruian:schemas:ParcelaIntTypy:v1" xmlns:gml="http://www.opengis.net/gml/3.2">
  <pai:OriginalniHranice>
    <gml:Polygon>
      <gml:exterior>
        <gml:LinearRing><gml:posList>0 0  40 0  40 40  0 40  0 0</gml:posList></gml:LinearRing>
      </gml:exterior>
      <gml:interior>
        <gml:LinearRing><gml:posList>1 1  1 3  3 3  1 1</gml:posList></gml:LinearRing>
      </gml:interior>
      <gml:interior>
        <gml:Ring>
          <gml:curveMember><gml:Curve><gml:segments>
            <gml:ArcString><gml:posList>10 20  20 30  30 20</gml:posList></gml:ArcString>
          </gml:segments></gml:Curve></gml:curveMember>
          <gml:curveMember><gml:LineString><gml:posList>30 20  10 20</gml:posList></gml:LineString></gml:curveMember>
        </gml:Ring>
      </gml:interior>
    </gml:Polygon>
  </pai:OriginalniHranice>
</pai:Geometrie>
XML;

$parser = new GeometryParser();
$geometry = simplexml_load_string($xml)->children('pai', true);
$rings = $parser->parsePolygon($geometry);
if (count($rings) !== 3 || $rings[0][1] !== [40.0, 0.0] || $rings[1][1] !== [1.0, 3.0]) {
    throw new RuntimeException('Expected an exterior followed by two holes.');
}

$arc = $rings[2];
if (array_pop($arc) !== $arc[0] || $arc[0] !== [10.0, 20.0] || end($arc) !== [30.0, 20.0]) {
    throw new RuntimeException('The curved hole must close with a straight segment.');
}
foreach ($arc as $i => [$x, $y]) {
    if ($y < 20 || abs(hypot($x - 20, $y - 20) - 10) > 1e-8 || ($i && $x <= $arc[$i - 1][0])) {
        throw new RuntimeException('Expected the upper semicircle from left to right.');
    }
    if ($i > 0) {
        [$prevX, $prevY] = $arc[$i - 1];
        $midpointRadius = hypot(($x + $prevX) / 2 - 20, ($y + $prevY) / 2 - 20);
        if (10 - $midpointRadius > 0.05) {
            throw new RuntimeException('Chord deviation exceeds 5 cm.');
        }
    }
}

echo "OK\n";
