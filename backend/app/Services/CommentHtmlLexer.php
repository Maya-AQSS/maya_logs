<?php

declare(strict_types=1);

namespace App\Services;

use HTMLPurifier_Lexer_DOMLex;
use HTMLPurifier_Token_End;
use HTMLPurifier_Token_Start;
use HTMLPurifier_Token_Tag;
use OverflowException;

/**
 * Rechaza el HTML pequeño que HTMLPurifier convertiría en enorme.
 *
 * Al arreglar el anidamiento vuelve a abrir, en cada bloque, los enlaces y las etiquetas de formato que
 * lo envuelven, con sus atributos, así que unas se multiplican por otras. Aquí ya se sabe qué envuelve a
 * qué y todavía no se ha copiado nada.
 */
final class CommentHtmlLexer extends HTMLPurifier_Lexer_DOMLex
{
    /** El editor pone el formato dentro de cada párrafo: sus comentarios no se acercan. */
    private const int MAX_COPIED_BYTES = 5_000_000;

    /** Lo que se cuenta por cada etiqueta, aunque no lleve atributos: copiada ocupa unos 2 KB en memoria. */
    private const int TAG_BYTES = 200;

    /**
     * @throws OverflowException
     */
    public function tokenizeHTML($html, $config, $context)
    {
        $tokens = parent::tokenizeHTML($html, $config, $context);
        $elements = $config->getHTMLDefinition()->info;

        $copied = 0;
        $enclosing = 0;
        $open = [];

        foreach ($tokens as $token) {
            if ($token instanceof HTMLPurifier_Token_End) {
                $enclosing -= array_pop($open) ?? 0;
            } elseif ($token instanceof HTMLPurifier_Token_Tag) {
                $copied += $enclosing;

                if ($copied > self::MAX_COPIED_BYTES) {
                    throw new OverflowException('El HTML del comentario se multiplicaría al sanearlo.');
                }

                if ($token instanceof HTMLPurifier_Token_Start) {
                    $enclosing += $open[] = ($elements[$token->name]->formatting ?? false)
                        ? self::TAG_BYTES + strlen(implode('', $token->attr).implode('', array_keys($token->attr)))
                        : 0;
                }
            }
        }

        return $tokens;
    }
}
