import SwiftUI
import XCTest
@testable import KartaLikvidnosti

final class ReportAccessTests: XCTestCase {
    @MainActor
    func testBlockedLoginAndSessionReplacement() async throws {
        let user = try JSONDecoder().decode(UserDto.self, from: Data(#"{"id":42,"is_blocked":true}"#.utf8))
        let session = Session()
        TokenStore.token = "blocked-test-session"
        defer { TokenStore.token = nil }
        await session.setCurrent(user)
        XCTAssertTrue(TokenStore.isBlocked)
        TokenStore.token = "next-test-session"
        TokenStore.setBlocked(true, authorization: "Bearer blocked-test-session")
        XCTAssertFalse(TokenStore.isBlocked)
    }

    @MainActor
    func testScreenshots() async throws {
        let selection = FiltersResult(instruments: ["gold", "platinum", "brent"], statuses: ["hot", "actual", "inactual"])
        try await capture(FiltersSheet(initial: selection, onApply: { _ in }, onClose: {}), name: "filters")
        try await capture(FiltersSheet(initial: FiltersResult(instruments: ["copper"], statuses: ["review"]),
                                      instrumentOptions: [("copper", "Медь"), ("gas", "Природный газ")],
                                      statusOptions: [("review", "Обзор рынка"), ("archive", "Архив")],
                                      onApply: { _ in }, onClose: {}), name: "catalog")
        try await capture(BlockedAccountView(leaving: false, logout: {}), name: "blocked")
    }

    @MainActor
    private func capture<V: View>(_ view: V, name: String) async throws {
        let scene = try XCTUnwrap(UIApplication.shared.connectedScenes.compactMap { $0 as? UIWindowScene }.first)
        let window = UIWindow(windowScene: scene)
        window.overrideUserInterfaceStyle = .dark
        window.rootViewController = UIHostingController(rootView: view)
        window.makeKeyAndVisible()
        defer { window.isHidden = true }
        try await Task.sleep(nanoseconds: 500_000_000)
        let image = UIGraphicsImageRenderer(bounds: window.bounds).image { _ in
            window.drawHierarchy(in: window.bounds, afterScreenUpdates: true)
        }
        let attachment = XCTAttachment(data: try XCTUnwrap(image.pngData()), uniformTypeIdentifier: "public.png")
        attachment.name = name
        attachment.lifetime = .keepAlways
        add(attachment)
    }
}
