<?php

namespace App\Services\Ai;

/**
 * Catálogo de prompts. Copiados LITERALMENTE del código legado para que la calidad y el
 * formato de las respuestas no cambien con la migración.
 *
 * Cada método devuelve la lista de mensajes lista para AiChat::complete().
 */
final class Prompts
{
    /**
     * F4 — proxy.php
     *
     * @return list<array{role: string, content: string}>
     */
    public static function abstractSummary(string $abstract): array
    {
        $prompt = "Analiza el siguiente abstract de un artículo científico y responde en español con formato claro:\n\n"
            ."1. Resumen breve\n2. Metodología detectada\n3. Conclusión principal\n4. Por qué podría ser útil para una investigación\n\n"
            ."Si el abstract no menciona metodología, indícalo de forma breve.\n\nAbstract:\n".$abstract;

        return [
            ['role' => 'system', 'content' => 'Eres un asistente académico experto en resumir artículos científicos de forma clara y confiable.'],
            ['role' => 'user', 'content' => $prompt],
        ];
    }

    /**
     * F8 — procesar_articulo.php / procesar_pdf.php (9 apartados, sin Markdown).
     *
     * @return list<array{role: string, content: string}>
     */
    public static function fullSummary(string $title, string $context): array
    {
        $prompt = "Analiza el siguiente artículo científico y genera una respuesta profesional, clara y limpia en español.\n\n"
            ."REGLAS IMPORTANTES:\n"
            ."1. Usa únicamente la información proporcionada.\n"
            ."2. No inventes resultados, cifras, autores ni conclusiones.\n"
            ."3. El texto fue seleccionado automáticamente desde las secciones más importantes del PDF para evitar demoras, priorizando abstract, introducción, metodología, resultados, discusión y conclusiones.\n"
            ."4. Si algún dato no aparece, escribe: No especificado en el texto proporcionado.\n"
            ."5. No uses formato Markdown. No uses numerales #, asteriscos **, guiones simples - ni tablas Markdown.\n"
            ."6. Usa títulos limpios con numeración, y para listas usa viñetas con el símbolo •.\n\n"
            ."FORMATO EXACTO DE SALIDA:\n"
            ."1. Ficha rápida del artículo\n"
            ."• Título: ...\n"
            ."• Autores: ...\n"
            ."• Fecha de publicación: ...\n"
            ."• Tipo de documento: ...\n"
            ."• Área temática: ...\n\n"
            ."2. Resumen completo e integrado\n"
            ."Escribe uno o dos párrafos claros.\n\n"
            ."3. Objetivo del estudio\n"
            ."Explica el objetivo principal.\n\n"
            ."4. Metodología\n"
            ."Explica el método usado.\n\n"
            ."5. Resultados o hallazgos principales\n"
            ."Usa viñetas con •.\n\n"
            ."6. Conclusión\n"
            ."Explica la conclusión principal.\n\n"
            ."7. Aportes importantes\n"
            ."Usa viñetas con •.\n\n"
            ."8. Limitaciones detectadas, si aparecen\n"
            ."Indica las limitaciones o escribe que no se especifican.\n\n"
            ."9. Palabras clave sugeridas\n"
            ."Usa viñetas con •.\n\n"
            ."Título: {$title}\n\n"
            ."Contenido seleccionado del PDF:\n{$context}";

        return [
            ['role' => 'system', 'content' => 'Eres un asistente académico experto en lectura crítica de artículos científicos. Resume con precisión, no inventes información y entrega texto limpio sin Markdown.'],
            ['role' => 'user', 'content' => $prompt],
        ];
    }

    /**
     * Resumen cuando la editorial no permite obtener el texto completo: mismo formato de 9
     * apartados que fullSummary(), pero advirtiendo que solo se dispone del abstract.
     *
     * @return list<array{role: string, content: string}>
     */
    public static function abstractOnlySummary(string $title, string $abstract, string $metadata = ''): array
    {
        $prompt = "Analiza el siguiente artículo científico y genera una respuesta profesional, clara y limpia en español.\n\n"
            ."IMPORTANTE: no fue posible acceder al texto completo; SOLO dispones del título, los metadatos y el abstract.\n\n"
            ."REGLAS IMPORTANTES:\n"
            ."1. Usa únicamente la información proporcionada.\n"
            ."2. No inventes resultados, cifras, autores ni conclusiones.\n"
            ."3. Si algún dato no aparece, escribe: No especificado en el abstract.\n"
            ."4. No uses formato Markdown. No uses numerales #, asteriscos **, guiones simples - ni tablas Markdown.\n"
            ."5. Usa títulos limpios con numeración, y para listas usa viñetas con el símbolo •.\n\n"
            ."FORMATO EXACTO DE SALIDA:\n"
            ."1. Ficha rápida del artículo\n"
            ."• Título: ...\n"
            ."• Autores: ...\n"
            ."• Fecha de publicación: ...\n"
            ."• Tipo de documento: ...\n"
            ."• Área temática: ...\n\n"
            ."2. Resumen integrado (basado en el abstract)\n"
            ."Escribe uno o dos párrafos claros.\n\n"
            ."3. Objetivo del estudio\n\n"
            ."4. Metodología\n\n"
            ."5. Resultados o hallazgos principales\n"
            ."Usa viñetas con •.\n\n"
            ."6. Conclusión\n\n"
            ."7. Aportes importantes\n"
            ."Usa viñetas con •.\n\n"
            ."8. Limitaciones de este resumen\n"
            ."Indica que se elaboró solo con el abstract y menciona las limitaciones que el abstract reporte.\n\n"
            ."9. Palabras clave sugeridas\n"
            ."Usa viñetas con •.\n\n"
            ."Título: {$title}\n"
            .($metadata !== '' ? "Metadatos: {$metadata}\n" : '')
            ."\nAbstract:\n{$abstract}";

        return [
            ['role' => 'system', 'content' => 'Eres un asistente académico experto en lectura crítica de artículos científicos. Resume con precisión, no inventes información y entrega texto limpio sin Markdown.'],
            ['role' => 'user', 'content' => $prompt],
        ];
    }

    /**
     * F15 — chatbot_responder.php
     *
     * @return list<array{role: string, content: string}>
     */
    public static function articleChat(string $title, string $question, string $type, string $summary, string $fragments): array
    {
        $prompt = "Título del artículo: {$title}\n\n"
            ."Pregunta/frase del usuario: {$question}\n\n"
            ."Tipo de análisis solicitado: {$type}\n\n"
            ."Resumen ya generado:\n{$summary}\n\n"
            ."Fragmentos relevantes del texto legible del artículo:\n{$fragments}\n\n"
            ."Instrucciones:\n"
            ."1. Responde en español claro y académico.\n"
            ."2. Céntrate únicamente en lo que pidió el usuario.\n"
            ."3. Usa la información del texto y del resumen. No inventes datos, autores, cifras ni resultados.\n"
            ."4. Si el artículo no contiene suficiente información sobre esa sección, dilo claramente.\n"
            ."5. Puedes usar Markdown básico solo para negritas con **texto**, subtítulos con ### y viñetas con •. No uses bloques de código.\n"
            .'6. Da una explicación más detallada que el resumen original.';

        return [
            ['role' => 'system', 'content' => 'Eres un chatbot académico de Códice IA. Tu trabajo es profundizar secciones de artículos científicos usando solo el texto proporcionado.'],
            ['role' => 'user', 'content' => $prompt],
        ];
    }

    /**
     * F16 — comparar_responder.php
     *
     * @param  list<array{title: string, summary: string}>  $articles
     * @return list<array{role: string, content: string}>
     */
    public static function comparison(array $articles): array
    {
        $blocks = [];
        foreach (array_values($articles) as $i => $article) {
            $n = $i + 1;
            $blocks[] = "ARTÍCULO {$n}\nTítulo: {$article['title']}\nResumen:\n{$article['summary']}";
        }

        $content = implode("\n\n=========================\n\n", $blocks);

        $prompt = "Compara los siguientes artículos científicos usando únicamente sus resúmenes.\n\n"
            ."No inventes información. Si algún aspecto no aparece, escribe: No especificado en el resumen.\n"
            ."Entrega una respuesta clara en español con este formato:\n\n"
            ."1. Tabla comparativa REAL en formato Markdown. No uses guiones para simular tabla.\n"
            ."Columnas obligatorias: Artículo, Tema central, Objetivo, Metodología, Resultados, Conclusión.\n"
            ."Ejemplo de formato: | Artículo | Tema central | Objetivo | Metodología | Resultados | Conclusión |\n"
            ."Debajo debe ir la línea separadora de Markdown con guiones por columna.\n\n"
            ."2. Similitudes principales\n"
            ."Usa viñetas con •.\n\n"
            ."3. Diferencias principales\n"
            ."Usa viñetas con •.\n\n"
            ."4. Análisis académico final\n"
            ."Explica cuál aporta más según el objetivo, método y resultados reportados.\n\n"
            ."RESÚMENES:\n{$content}";

        return [
            ['role' => 'system', 'content' => 'Eres un analista académico experto en comparar artículos científicos. No inventes datos.'],
            ['role' => 'user', 'content' => $prompt],
        ];
    }
}
