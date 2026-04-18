import Foundation
import Combine

@MainActor
class APIClient: ObservableObject {
    static let shared = APIClient()
    
    @Published var isLoading = false
    @Published var error: APIError?
    
    private let baseURL: String
    private let session: URLSession
    private var authToken: String?
    
    init(baseURL: String = "http://localhost:8087/wp-json/lh-streaming/v1") {
        self.baseURL = baseURL
        
        let config = URLSessionConfiguration.default
        config.timeoutIntervalForRequest = 30
        self.session = URLSession(configuration: config)
    }
    
    func setAuthToken(_ token: String?) {
        self.authToken = token
    }
    
    // MARK: - Videos
    
    func fetchVideos(genre: String? = nil, page: Int = 1, perPage: Int = 20) async throws -> [Video] {
        var components = URLComponents(string: "\(baseURL)/videos")!
        var queryItems = [
            URLQueryItem(name: "page", value: "\(page)"),
            URLQueryItem(name: "per_page", value: "\(perPage)")
        ]
        if let genre = genre {
            queryItems.append(URLQueryItem(name: "genre", value: genre))
        }
        components.queryItems = queryItems
        
        return try await request(url: components.url!)
    }
    
    func fetchVideo(id: Int) async throws -> Video {
        let url = URL(string: "\(baseURL)/videos/\(id)")!
        return try await request(url: url)
    }
    
    func fetchFeaturedVideos() async throws -> [Video] {
        let url = URL(string: "\(baseURL)/videos/featured")!
        return try await request(url: url)
    }
    
    func searchVideos(query: String) async throws -> [Video] {
        var components = URLComponents(string: "\(baseURL)/videos/search")!
        components.queryItems = [URLQueryItem(name: "q", value: query)]
        return try await request(url: components.url!)
    }
    
    // MARK: - Genres
    
    func fetchGenres() async throws -> [Genre] {
        let url = URL(string: "\(baseURL)/genres")!
        return try await request(url: url)
    }
    
    // MARK: - User
    
    func login(email: String, password: String) async throws -> AuthResponse {
        let url = URL(string: "\(baseURL)/auth/login")!
        let body = LoginRequest(email: email, password: password)
        return try await request(url: url, method: "POST", body: body)
    }
    
    func register(email: String, password: String, displayName: String) async throws -> AuthResponse {
        let url = URL(string: "\(baseURL)/auth/register")!
        let body = RegisterRequest(email: email, password: password, displayName: displayName)
        return try await request(url: url, method: "POST", body: body)
    }
    
    func fetchCurrentUser() async throws -> User {
        let url = URL(string: "\(baseURL)/auth/me")!
        let wrapper: UserWrapper = try await request(url: url, requiresAuth: true)
        return wrapper.user
    }
    
    // MARK: - Favorites
    
    func fetchFavorites() async throws -> [Video] {
        let url = URL(string: "\(baseURL)/user/favorites")!
        return try await request(url: url, requiresAuth: true)
    }
    
    func addFavorite(videoId: Int) async throws {
        let url = URL(string: "\(baseURL)/user/favorites/\(videoId)")!
        let _: EmptyResponse = try await request(url: url, method: "POST", requiresAuth: true)
    }
    
    func removeFavorite(videoId: Int) async throws {
        let url = URL(string: "\(baseURL)/user/favorites/\(videoId)")!
        let _: EmptyResponse = try await request(url: url, method: "DELETE", requiresAuth: true)
    }
    
    // MARK: - Watch History
    
    func updateWatchProgress(videoId: Int, progress: Double) async throws {
        let url = URL(string: "\(baseURL)/user/history/\(videoId)")!
        let body = ["progress": progress]
        let _: EmptyResponse = try await request(url: url, method: "POST", body: body, requiresAuth: true)
    }
    
    func fetchWatchHistory() async throws -> [Video] {
        let url = URL(string: "\(baseURL)/user/history")!
        return try await request(url: url, requiresAuth: true)
    }
    
    // MARK: - Private
    
    private func request<T: Decodable>(
        url: URL,
        method: String = "GET",
        body: (any Encodable)? = nil,
        requiresAuth: Bool = false
    ) async throws -> T {
        var request = URLRequest(url: url)
        request.httpMethod = method
        request.setValue("application/json", forHTTPHeaderField: "Content-Type")
        request.setValue("application/json", forHTTPHeaderField: "Accept")
        
        if requiresAuth {
            guard let token = authToken else {
                throw APIError.unauthorized
            }
            request.setValue("Bearer \(token)", forHTTPHeaderField: "Authorization")
        }
        
        if let body = body {
            request.httpBody = try JSONEncoder().encode(body)
        }
        
        isLoading = true
        defer { isLoading = false }
        
        do {
            let (data, response) = try await session.data(for: request)
            
            guard let httpResponse = response as? HTTPURLResponse else {
                throw APIError.invalidResponse
            }
            
            switch httpResponse.statusCode {
            case 200...299:
                let decoder = JSONDecoder()
                decoder.dateDecodingStrategy = .iso8601
                return try decoder.decode(T.self, from: data)
            case 401:
                throw APIError.unauthorized
            case 404:
                throw APIError.notFound
            default:
                throw APIError.serverError(httpResponse.statusCode)
            }
        } catch let error as APIError {
            self.error = error
            throw error
        } catch let error as DecodingError {
            let apiError = APIError.decodingError(error)
            self.error = apiError
            throw apiError
        } catch {
            let apiError = APIError.networkError(error)
            self.error = apiError
            throw apiError
        }
    }
}

private struct UserWrapper: Decodable {
    let user: User
}

struct EmptyResponse: Decodable {}

enum APIError: LocalizedError {
    case invalidResponse
    case unauthorized
    case notFound
    case serverError(Int)
    case networkError(Error)
    case decodingError(Error)
    
    var errorDescription: String? {
        switch self {
        case .invalidResponse:
            return "Invalid server response"
        case .unauthorized:
            return "Please log in to continue"
        case .notFound:
            return "Content not found"
        case .serverError(let code):
            return "Server error (\(code))"
        case .networkError(let error):
            return "Network error: \(error.localizedDescription)"
        case .decodingError(let error):
            return "Data error: \(error.localizedDescription)"
        }
    }
}
