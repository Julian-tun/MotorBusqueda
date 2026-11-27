<x-error-page code="404" icon="file-question" title="Página no encontrada" :message="$exception->getMessage() ?: 'La página que buscas no existe o fue movida.'" />
