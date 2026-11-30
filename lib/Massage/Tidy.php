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

namespace Manner\Massage;

use Dom\Element;
use Dom\XPath;
use Exception;
use Manner\DOM;
use Manner\Indentation;
use Manner\Node;

class Tidy
{

    /**
     * @param XPath $xpath
     * @throws Exception
     */
    public static function doAll(XPath $xpath): void
    {
        /** @var Element $el */

        // NB: we do not want <dd>s here:
        $els = $xpath->query(
          '//h:div[starts-with(@indent, "-")] | //h:p[starts-with(@indent, "-")] | //h:pre[starts-with(@indent, "-")] | //h:ul[starts-with(@indent, "-")] | //h:dl[starts-with(@indent, "-")] | //h:table[starts-with(@indent, "-")]'
        );
        foreach ($els as $el) {
            Indentation::popOut($el);
        }

        $divs = $xpath->query('//h:div');
        foreach ($divs as $el) {
            $oneChild = $el->childNodes->length === 1;

            $indentation = Indentation::get($el);

            if (!$indentation) {
                if (
                  $oneChild &&
                  $el->firstChild->localName === 'p' &&
                  !Indentation::isSet($el->firstChild) &&
                  $el->firstChild->hasAttribute('implicit') &&
                  DOM::isTag($el->previousSibling, 'p')
                ) {
                    if (!DOM::isTag($el->previousSibling->lastChild, 'br')) {
                        $el->previousSibling->appendChild($el->ownerDocument->createElement('br'));
                    }
                    DOM::extractContents($el->previousSibling, $el->firstChild);
                    $el->parentNode->removeChild($el);
                } elseif (!$el->getAttribute('class')) {
                    Node::remove($el);
                }
            } elseif ($oneChild && DOM::isTag($el->firstChild, ['pre', 'ul', 'ol', 'dl'])) {
                DIV::removeDIVWithSingleChild($el);
            }
        }


        DL::mergeAdjacentAndConvertLoneDD($xpath);

        Node::removeAttributeAll($xpath->query('//h:dd[@indent]'), 'indent');

        $ps = $xpath->query('//h:p');
        foreach ($ps as $p) {
            P::tidy($p);
        }

        // NB: can't really do the same for <dd>s they need the inner <p> to have some sanity in how they are rendered.
        $els = $xpath->query('//h:ul | //h:ol');
        foreach ($els as $el) {
            HTMLList::removeLonePs($el);
        }

        $els = $xpath->query('//h:li');
        foreach ($els as $el) {
            LI::tidy($el);
        }

        $els = $xpath->query('//h:dt');
        foreach ($els as $el) {
            DT::tidy($el);
        }

        $els = $xpath->query('//h:pre');
        foreach ($els as $el) {
            PRE::tidy($el);
        }
    }

    public static function indentAttributeToClass(XPath $xpath): void
    {
        $els = $xpath->query(
          '//h:div[@indent] | //h:p[@indent] | //h:dl[@indent] | //h:dt[@indent] | //h:pre[@indent] | //h:ul[@indent] | //h:ol[@indent] | //h:table[@indent]'
        );
        foreach ($els as $el) {
            if (DOM::isTag($el, ['ul', 'ol'])) {
                // Remove indent on lists as they get indented by default in html anyway
                $el->removeAttribute('indent');
            } else {
                $indentVal = Indentation::get($el);
                if ($indentVal) {
                    $el->setAttribute('class', 'indent-' . $indentVal);
                }
                Indentation::remove($el);
                if (!$indentVal && $el->localName === 'div') {
                    Node::remove($el);
                }
            }
        }
        $els = $xpath->query('//h:p[@implicit]');
        foreach ($els as $el) {
            $el->removeAttribute('implicit');
        }
    }

}
