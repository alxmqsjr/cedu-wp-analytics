Painel de dados do portal para administradores, com gráficos, tabelas filtráveis e download de qualquer recorte em XLSX ou CSV.

== Descrição ==

O CEdu WP Analytics reúne num só painel os números do portal. Cada tela tem indicadores, gráficos com a tabela de dados ao lado e listas com filtros, ordenação e o botão "Exportar", que gera o recorte visível em XLSX (com aba de metadados) ou CSV.

Telas: Início (números e alertas), Usuários, Acervo, Campanhas, Instituições, Formação (cursos do Moodle e participação nas campanhas), Conteúdo (publicações e comentários), Mídia e downloads, Formulários, Segurança, Buscas e acessos (buscas, 404, redirecionamentos, Google Analytics 4 e Search Console), Relatórios, Plataforma (plugins, tema e ambiente) e Sobre. Acervo, Campanhas, Instituições e Formação vêm do perfil do Cemaden Educação (`includes/perfis/cemaden/`); o núcleo é genérico.

* Visível só para quem tem a capacidade `manage_options`, nas telas e na API.
* Só lê os dados do site. Exceções: a data do último login (meta de usuário própria) e o encurtamento dos IPs antigos do Download Monitor, que só roda quando um administrador clica e confirma.
* Nomes e e-mails aparecem nas tabelas; CPF, gênero, raça/cor, telefone, IP e navegador nunca aparecem na tela.
* Exportação em lotes, sem arquivos no disco: as partes ficam no banco por até duas horas. Proteção contra fórmulas em CSV.
* Registro de exportações (quem, quando, lista, filtros, colunas, linhas, anonimizada ou não) e relatórios salvos, compartilhados entre os administradores.
* Exportação anonimizada: remove as colunas pessoais e troca identificadores por códigos estáveis.
* Integração com as ferramentas de privacidade do WordPress (exportar e apagar dados pessoais).
* Sem CDN e sem Composer: as bibliotecas vêm dentro do plugin.
