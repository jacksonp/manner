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

namespace Manner;

use Dom\HTMLDocument;
use Exception;

class Manner
{

    /**
     * @param array $fileLines
     * @return HTMLDocument
     * @throws Exception
     */
    public static function roffToDOM(array $fileLines): HTMLDocument
    {
        $dom = HTMLDocument::createFromString('<!DOCTYPE html><html><head></head><body></body></html>');

        $manPageContainer = $dom->body;

        $man = Man::instance();
        $man->reset();

        $strippedLines = Preprocessor::strip($fileLines);
        Roff::parse($manPageContainer, $strippedLines);
        Massage\Body::trimNodesBeforeH1($dom);
        Massage\P::removeEmpty($dom);
        Massage\DL::mergeAdjacentAndConvertLoneDD($dom);
        Massage\Remap::doAll($dom);
        Massage\Indents::recalculate($dom);
        Massage\DIV::removeDIVsWithSingleChild($dom);
        DOM::massage($manPageContainer);
        Massage\Tidy::doAll($dom);
        Massage\DL::checkPrecedingNodes($dom);
        Massage\Tidy::indentAttributeToClass($dom);
        Massage\Block::coalesceAdjacentChildren($dom);
        Massage\DL::CreateOLs($dom);

        return $dom;
    }


    /**
     * @param array $fileLines
     * @param string|null $outputFile
     * @param bool $bodyOnly
     * @throws Exception
     */
    public static function roffToHTML(array $fileLines, ?string $outputFile = null, bool $bodyOnly = false): void
    {
        $dom  = self::roffToDOM($fileLines);
        $html = $dom->saveHtml($dom->body) . PHP_EOL;

        $man = Man::instance();

        // Remove \& chars aka zero width space.
        $html   = str_replace(Text::ZERO_WIDTH_SPACE_HTML, '', $html);
        $title  = Text::trimAndRemoveZWSUTF8($man->title);
        $extra1 = Text::trimAndRemoveZWSUTF8($man->extra1);
        $extra2 = Text::trimAndRemoveZWSUTF8($man->extra2);
        $extra3 = Text::trimAndRemoveZWSUTF8($man->extra3);

        if (!$title) {
            $title = 'UNTITLED';
        }

        if ($bodyOnly) {
            echo $html;

            return;
        }

        $manPageInfo = '<meta name="man-page-info" data-extra1="' . htmlspecialchars($extra1)
          . '" data-extra2="' . htmlspecialchars($extra2)
          . '" data-extra3="' . htmlspecialchars($extra3)
          . '">'
          . '<!-- Created with manner: https://www.mankier.com/manner -->';

        if (is_null($outputFile)) {
            echo '<!DOCTYPE html>',
            '<meta charset="utf-8">',
            $manPageInfo,
            '<title>', htmlspecialchars($title), '</title>',
            $html;
        } else {
            $fp = fopen($outputFile, 'w');
            fwrite($fp, '<!DOCTYPE html>');
            fwrite($fp, '<meta charset="utf-8">');
            fwrite($fp, $manPageInfo);
            fwrite($fp, '<title>' . htmlspecialchars($title) . '</title>');
            fwrite($fp, $html);
            fclose($fp);
        }
    }

}
