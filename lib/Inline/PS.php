<?php

/**
 * manner: convert troff man pages to semantic HTML
 * Copyright (C) 2024  Jackson Pauls
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */
declare(strict_types=1);

namespace Manner\Inline;

use Dom\XMLDocument;
use Dom\Element;
use Exception;
use Manner\Block\Template;
use Manner\DOM;
use Manner\Node;
use Manner\Request;
use Manner\Roff;

class PS implements Template
{

    /**
     * @param Element $parentNode
     * @param array $lines
     * @param array $request
     * @param bool $needOneLineOnly
     * @return Element|null
     * @throws Exception
     */
    public static function checkAppend(
      Element $parentNode,
      array &$lines,
      array $request,
      bool $needOneLineOnly = false
    ): ?Element {
        array_shift($lines);

        $foundEnd = false;

        $picLines = [];
        while ($request = Request::getLine($lines)) {
            if ($request['request'] === 'TP') {
                // Pretend the .PS never happened, e.g. pear.1:
                for ($i = count($picLines) - 1; $i >= 0; --$i) {
                    array_unshift($lines, $picLines[$i]);
                }

                return $parentNode;
            }

            array_shift($lines);

            if ($request['request'] === 'PE') {
                $foundEnd = true;
                break;
            } else {
                $picLines[] = $request['raw_line'];
            }
        }

        if (!$foundEnd) {
            throw new Exception('PS without PE or TS.');
        }

        if ($parentNode->localName === 'p') {
            $parentNode = $parentNode->parentNode;
        }

        if (count($picLines) > 0) {
            self::appendPic($parentNode, $picLines);
        }

        return $parentNode;
    }

    /**
     * @throws Exception
     */
    public static function appendPic(Element $parentNode, array $lines): void
    {
        $picString = implode(PHP_EOL, $lines);

        $tmpFileName      = tempnam('/tmp', 'pic-');
        $tmpSVGFileName   = $tmpFileName . '.svg';
        $tmpErrorFileName = $tmpFileName . '.err';

        file_put_contents($tmpFileName, '.PS' . PHP_EOL . $picString . PHP_EOL . '.PE' . PHP_EOL);

        exec(
          'pic2plot --font-size 0.0125 --bg-color none -T svg ' . $tmpFileName . ' > ' . $tmpSVGFileName
          . ' 2> ' . $tmpErrorFileName,
          $output,
          $returnVar
        );
        if (is_file($tmpErrorFileName)) {
            $pic2plotError = trim(file_get_contents($tmpErrorFileName) ?: '');
            unlink($tmpErrorFileName);
        } else {
            $pic2plotError = '';
        }

        if ($returnVar !== 0) {
            // See e.g. pt_astree.n
            $newLines = array_map(fn(string $s): string => str_replace('\\&', '', $s), $lines);

            try {
                Roff::parse($parentNode, $newLines);
            } catch (\Throwable $fallbackError) {
                $errorMessage = 'Failed to render Pic input with pic2plot';
                if ($pic2plotError !== '') {
                    $errorMessage .= ':' . PHP_EOL . $pic2plotError;
                }
                $errorMessage .= PHP_EOL . 'Roff fallback failed: ' . $fallbackError->getMessage();

                throw new Exception($errorMessage, 0, $fallbackError);
            }

            return;
        }

        exec(
          'inkscape --vacuum-defs --export-id=content --export-id-only --export-plain-svg --export-overwrite ' . $tmpSVGFileName,
          $output,
          $returnVar
        );
        if ($returnVar !== 0) {
            $pre = $parentNode->ownerDocument->createElement('pre');
            $pre->appendChild($parentNode->ownerDocument->createTextNode('[.PS MKERR2 - failed to render]'));
            $parentNode->appendChild($pre);

            return;
        }

        $svgDocString = file_get_contents($tmpSVGFileName);

        $svgDoc = XMLDocument::createFromString($svgDocString);

        $svg = $svgDoc->getElementsByTagName('svg')->item(0);

        if (is_null($svg)) {
            $pre = $parentNode->ownerDocument->createElement('pre');
            $pre->appendChild($parentNode->ownerDocument->createTextNode('[.PS MKERR3 - failed to render]'));
            $parentNode->appendChild($pre);

            return;
        }

        /* @var Element $svgNode */
        $svgNode = $parentNode->ownerDocument->importNode($svg, true);

        while (
          $svgNode->firstChild &&
          (!DOM::isElementNode($svgNode->firstChild) || $svgNode->firstChild->getAttribute("id") !== "content")
        ) {
            $svgNode->removeChild($svgNode->firstChild);
        }

        Node::removeIds($svgNode);
        Node::replaceGlyphs($svgNode);

        $svgNode->removeAttribute('xmlns');
        $svgNode->removeAttribute('xmlns:svg');

        $textNodes = $svgNode->getElementsByTagName('text');
        foreach ($textNodes as $textNode) {
            $textNode->removeAttribute('font-family');
        }

        $div = $parentNode->ownerDocument->createElement('div');
        Node::addClass($div, 'svg-container');
        $div = $parentNode->appendChild($div);

        $div->appendChild($svgNode);
    }

}
