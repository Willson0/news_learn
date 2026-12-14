package app.karta.likvidnosti.ui.theme

import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp

fun hex(value: String): Color {
    val s = value.trim().removePrefix("#")
    val v = s.toLong(16)
    return if (s.length == 8) {
        Color(
            red = ((v shr 24) and 0xFF).toInt(),
            green = ((v shr 16) and 0xFF).toInt(),
            blue = ((v shr 8) and 0xFF).toInt(),
            alpha = (v and 0xFF).toInt(),
        )
    } else {
        Color(
            red = ((v shr 16) and 0xFF).toInt(),
            green = ((v shr 8) and 0xFF).toInt(),
            blue = (v and 0xFF).toInt(),
        )
    }
}

object T {
    // MARK: - Фон экрана («Фон» — вертикальный градиент)
    val BgTop = hex("#1a1b1d")
    val BgMid = hex("#1e1f21")
    val BgBottom = hex("#161719")
    val Bg = BgTop

    val Background: Brush
        get() = Brush.verticalGradient(
            0.0f to BgTop,
            0.476f to BgMid,
            1.0f to BgBottom,
        )

    // MARK: - Поверхности
    val Surface = hex("#25262a")
    val Surface2Plate = hex("#2d2e35")
    val Surface2 = hex("#313131")
    /** «Second color» 20 % — заливка стеклянных элементов. */
    val SurfaceMuted = hex("#313131").copy(alpha = 0.2f)
    val GlassFill = hex("#313131").copy(alpha = 0.2f)
    val NavbarBg = hex("#161616").copy(alpha = 0.2f)
    val Badge = hex("#555555")
    val Black2 = Color.Black.copy(alpha = 0.4f)

    // MARK: - Текст
    val Text = Color.White
    val TextSecondary = Color.White.copy(alpha = 0.65f)
    val TextMuted = Color.White.copy(alpha = 0.4f)
    val IconMuted = TextMuted
    val Caption = Color.White.copy(alpha = 0.6f)
    val Black = Color.Black

    // MARK: - Акценты
    /** «red 100». */
    val Error = hex("#ff2a2a")
    val Danger = hex("#cf0e12").copy(alpha = 0.54f)
    val Green = hex("#629f00")
    val GreenSend = hex("#4e8f10")
    val GreenKnob = Green

    // MARK: - Градиенты (простые; составные заливки — в Fills)
    val GradientAccentSoft: Brush
        get() = Brush.horizontalGradient(
            0.0f to hex("#ffd900").copy(alpha = 0.2f),
            1.0f to hex("#1c4a00").copy(alpha = 0.2f),
        )

    /** Плотный вариант «active» (оба слоя поверх стекла). */
    val GradientAccent: Brush
        get() = Brush.horizontalGradient(
            0.0f to hex("#6b6a1c"),
            0.55f to hex("#3f5a18"),
            1.0f to hex("#1f4a12"),
        )

    val GradientAccentPurple: Brush
        get() = Brush.horizontalGradient(
            0.304f to hex("#572546").copy(alpha = 0.6f),
            1.0f to hex("#bd5197").copy(alpha = 0.6f),
        )

    val GradientPurpleSolid: Brush
        get() = Brush.horizontalGradient(listOf(hex("#572546"), hex("#bd5197")))

    val GradientPink: Brush
        get() = Brush.linearGradient(listOf(hex("#da517d"), hex("#ff0052")))

    /** Совместимость со старыми экранами. */
    val GradientPurpleBtn: Brush get() = GradientPurpleSolid

    val BottomFade: Brush
        get() = Brush.verticalGradient(listOf(hex("#1a1b1d").copy(alpha = 0f), hex("#1a1b1d")))

    val Holo: Brush
        get() = Brush.linearGradient(
            0.0f to hex("#c9c6d6"),
            0.18f to hex("#a9adbd"),
            0.34f to hex("#cfc3cf"),
            0.52f to hex("#b7c2bf"),
            0.70f to hex("#c7bcc9"),
            0.86f to hex("#a7adba"),
            1.0f to hex("#c4c7d2"),
        )

    // MARK: - Типографика (размеры из макета)
    val FsTitle = 24.sp
    val FsLg = 17.sp
    val FsMd = 16.sp
    val FsBase = 14.sp
    val FsSm = 12.sp

    // MARK: - Радиусы
    val RadiusCard = 24.dp
    val RadiusChip = 20.dp
    val RadiusPill = 60.dp
    val RadiusInput = 24.dp

    val ShapeCard = RoundedCornerShape(24.dp)
    val ShapeChip = RoundedCornerShape(20.dp)
    val ShapePill = RoundedCornerShape(60.dp)
    val ShapeInput = RoundedCornerShape(24.dp)

    // MARK: - Отступы и размеры (координаты кадра 393×852)
    val ScreenX = 16.dp
    val AppWidth = 393.dp
    val AppHeight = 852.dp
    val DesignStatusBar = 54.dp
    val TabBarInset = 104.dp
    val TitleTop = 94.dp
    val TopBarY = 78.dp
    val NavBarClearance = 130.dp
    val NavBarBottom = 45.dp
}
