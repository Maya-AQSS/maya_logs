---
layout: home

hero:
  name: "Log Management Dashboard"
  text: "Panel de gestión de logs multi-aplicación"
  tagline: Visualiza, filtra y archiva logs de error en tiempo real. API Laravel 13 y SPA React 19 sobre PostgreSQL. Sin login propio.
  actions:
    - theme: brand
      text: Descripción del Proyecto
      link: /0_descripcion_proyecto
    - theme: alt
      text: Épicas y Features
      link: /1_epics_and_features
    - theme: alt
      text: Ver en GitHub
      link: https://github.com/Maya-AQSS/log-management-dashboard

features:
  - icon: ⚡
    title: Dashboard en Tiempo Real
    details: Cards de resumen por tipo de error (Critical, High, Medium, Low, Others) actualizadas automáticamente mediante Server-Sent Events (SSE). La SPA consulta el evento y se repinta sin recargar la página.

  - icon: 🔍
    title: Filtrado y Búsqueda Avanzada
    details: Tabla paginada de logs con filtros por tipo, aplicación origen, rango de fechas y texto libre. Columnas ordenables. Filtros persistidos en URL (GET).

  - icon: 📦
    title: Archivado con Rich Text
    details: Guarda logs en el histórico con descripción editable, URL Tutorial y hilo de comentarios. Editor TipTap 3. Solo el autor puede editar sus propios comentarios.

  - icon: 📚
    title: Catálogo de Códigos de Error
    details: CRUD completo de error codes con clave compuesta (código + aplicación). Tabla con búsqueda y filtros. Los comentarios del catálogo siguen la misma lógica que el histórico.

  - icon: 🏗️
    title: Stack Laravel + React
    details: API REST con Laravel 13 (PHP 8.4) y SPA con React 19, Vite y TypeScript, en imágenes separadas.

  - icon: 🔒
    title: Seguro por Diseño
    details: Análisis STRIDE completo. Autenticación de sesión externa (mock en desarrollo), queries parametrizadas con Eloquent, sanitizado HTML en servidor (HTMLPurifier), credenciales en .env y usuario DB con permisos mínimos.
---
