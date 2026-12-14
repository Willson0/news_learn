package app.karta.likvidnosti.ui.components

import androidx.compose.animation.core.CubicBezierEasing
import androidx.compose.animation.core.Easing
import androidx.compose.animation.core.FiniteAnimationSpec
import androidx.compose.animation.core.spring
import androidx.compose.animation.core.tween

/** Figma EASE_IN_AND_OUT_BACK — cubic-bezier(0.7, -0.4, 0.4, 1.4). */
val EaseInOutBack: Easing = CubicBezierEasing(0.7f, -0.4f, 0.4f, 1.4f)

val EaseOutFigma: Easing = CubicBezierEasing(0f, 0f, 0.58f, 1f)

/** Figma EASE_IN_AND_OUT. */
val EaseInOutFigma: Easing = CubicBezierEasing(0.42f, 0f, 0.58f, 1f)

const val FigmaMs = 800

fun <T> figmaTween(): FiniteAnimationSpec<T> = tween(FigmaMs, easing = EaseInOutBack)

fun <T> figmaSlow(): FiniteAnimationSpec<T> = spring(dampingRatio = 20f / (2f * 8.944272f), stiffness = 80f)

/**
 * Та же кривая для прозрачности: выброс ease-in-out-back за пределы 0…1 срезается
 * (как в Figma и SwiftUI — прозрачность не бывает меньше 0 и больше 1).
 */
val EaseInOutBackAlpha: Easing = Easing { EaseInOutBack.transform(it).coerceIn(0f, 1f) }

fun <T> figmaFade(): FiniteAnimationSpec<T> = tween(FigmaMs, easing = EaseInOutBackAlpha)

// У кривой EaseInOutBack первые 200 мс почти нет движения, из-за чего отправка выглядит зависшей.
fun <T> chatSpring(): FiniteAnimationSpec<T> = spring(dampingRatio = 0.86f, stiffness = 420f)
