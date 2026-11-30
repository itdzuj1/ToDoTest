/**
 * Защищает маршруты /admin проверкой cookie-сессии.
 * CSRF, восстановление сессии и редирект на запрошенный маршрут появятся в срезе 5.
 */
export default defineNuxtRouteMiddleware(() => {
    // Заглушка: редиректа нет, пока не реализован useAdminSession.
})
