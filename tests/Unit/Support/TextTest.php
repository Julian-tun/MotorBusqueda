<?php

use App\Support\PaperId;
use App\Support\Text;

describe('Text::clean', function () {
    it('quita bytes nulos y caracteres de control y colapsa espacios', function () {
        expect(Text::clean("Hola\0 \x07mundo\t\t  bonito\n\n\n\n\nfin"))->toBe("Hola mundo bonito\n\n\nfin");
    });

    it('recorta respetando multibyte', function () {
        expect(Text::clean('áéíóú', 3))->toBe('áéí');
    });

    it('repara UTF-8 inválido', function () {
        expect(mb_check_encoding(Text::clean("ok \xC3\x28 ok"), 'UTF-8'))->toBeTrue();
    });
});

describe('Text::normalize', function () {
    it('normaliza saltos y espacios antes de puntuación', function () {
        expect(Text::normalize("a\r\nb   c ,d\n\n\n\ne"))->toBe("a\nb c,d\n\ne");
    });
});

describe('Text::limit', function () {
    it('no toca textos cortos', function () {
        expect(Text::limit('  corto ', 100))->toBe('corto');
    });

    it('corta en el último punto si está después del 65 %', function () {
        expect(Text::limit('Primera frase larga. Segunda', 25))->toBe('Primera frase larga.');
    });

    it('corta en seco si el punto está muy al principio', function () {
        expect(Text::limit('Hola. abcdefghijklmnopqrstuvwxyz', 20))->toBe('Hola. abcdefghijklmn');
    });
});

describe('Text::fileName', function () {
    it('genera nombres ASCII seguros', function () {
        expect(Text::fileName('Educación: ¿IA/ML? "2026"'))->toBe('Educacion_IA_ML_2026')
            ->and(Text::fileName('¿¿??', 's2:abc'))->toBe('s2_abc')
            ->and(Text::fileName(''))->toBe('resumen');
    });
});

describe('PaperId', function () {
    it('genera el id legado idéntico al de procesar_pdf.php', function () {
        expect(PaperId::legacy('Título', 'contexto'))->toBe('pdf_upload_sections_v1_'.md5('Título|contexto'));
    });

    it('genera ids estables por fuente', function () {
        expect(PaperId::fromSource('649def34f8be52c8b66281af98ae884c09aef38b'))->toBe('s2:649def34f8be52c8b66281af98ae884c09aef38b')
            ->and(PaperId::fromSource('W123', 'oa'))->toBe('oa:W123')
            ->and(PaperId::fromSource('oa:W123'))->toBe('oa:W123')
            ->and(PaperId::fromSource(''))->toBeNull()
            ->and(PaperId::fromSource('$ne'))->toBeNull();
    });

    it('valida el formato aceptado', function () {
        expect(PaperId::isValid('pdf_upload_sections_v1_'.md5('x')))->toBeTrue()
            ->and(PaperId::isValid('s2:abc-1.2'))->toBeTrue()
            ->and(PaperId::isValid('a b'))->toBeFalse()
            ->and(PaperId::isValid('{"$gt":""}'))->toBeFalse()
            ->and(PaperId::isValid(str_repeat('a', 201)))->toBeFalse();
    });
});
