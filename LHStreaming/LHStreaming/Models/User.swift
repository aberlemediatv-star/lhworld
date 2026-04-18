import Foundation

struct User: Identifiable, Codable {
    let id: Int
    let email: String
    let displayName: String
    let avatar: String?
    let subscription: Subscription?
    let favorites: [Int]
    let watchHistory: [WatchHistoryItem]
    let registered: String?
    
    enum CodingKeys: String, CodingKey {
        case id
        case email
        case displayName = "display_name"
        case avatar
        case subscription
        case favorites
        case watchHistory = "watch_history"
        case registered
    }
    
    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        id = try container.decode(Int.self, forKey: .id)
        email = try container.decode(String.self, forKey: .email)
        displayName = try container.decode(String.self, forKey: .displayName)
        avatar = try container.decodeIfPresent(String.self, forKey: .avatar)
        subscription = try container.decodeIfPresent(Subscription.self, forKey: .subscription)
        favorites = (try? container.decodeIfPresent([Int].self, forKey: .favorites)) ?? []
        watchHistory = (try? container.decodeIfPresent([WatchHistoryItem].self, forKey: .watchHistory)) ?? []
        registered = try container.decodeIfPresent(String.self, forKey: .registered)
    }
}

struct Subscription: Codable {
    let plan: SubscriptionPlan
    let status: SubscriptionStatus
    let expiresAt: String?
    
    enum CodingKeys: String, CodingKey {
        case plan
        case status
        case expiresAt = "expires_at"
    }
}

enum SubscriptionPlan: String, Codable {
    case free
    case monthly
    case yearly
    case lifetime
    
    var displayName: String {
        switch self {
        case .free: return "Free"
        case .monthly: return "Monthly"
        case .yearly: return "Yearly"
        case .lifetime: return "Lifetime"
        }
    }
}

enum SubscriptionStatus: String, Codable {
    case active
    case expired
    case cancelled
    case pending
    case inactive
    case paused
    case pastDue = "past_due"
}

struct WatchHistoryItem: Codable, Identifiable {
    var id: Int { videoId }
    let videoId: Int
    let progress: Double
    let lastWatched: String?
    
    enum CodingKeys: String, CodingKey {
        case videoId = "video_id"
        case progress
        case lastWatched = "last_watched"
    }
}

struct AuthResponse: Codable {
    let token: String
    let user: User
}

struct LoginRequest: Codable {
    let email: String
    let password: String
}

struct RegisterRequest: Codable {
    let email: String
    let password: String
    let displayName: String
    
    enum CodingKeys: String, CodingKey {
        case email
        case password
        case displayName = "display_name"
    }
}
