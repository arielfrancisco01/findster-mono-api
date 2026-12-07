# Ajustes da Fase 4
Copiar por cima dos ficheiros existentes (mantendo as pastas) e correr: php artisan test
- app/Support/NameMasker.php            -> asteriscos sempre "***"
- app/Support/DescriptionGuard.php      -> NOVO
- app/Services/DocumentService.php      -> valida a descrição na submissão
- app/Http/Resources/PublicDocumentResource.php -> expõe "description"
- tests/Unit/NameMaskerTest.php, tests/Unit/DescriptionGuardTest.php (novo), tests/Feature/DocumentTest.php
