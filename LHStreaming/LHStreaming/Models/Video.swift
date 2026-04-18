import Foundation

struct Video: Identifiable, Codable {
    let id: Int
    let title: String
    let slug: String
    let description: String
    let thumbnail: String?
    let duration: Int?
    let year: Int?
    let genres: [Genre]
    let sources: [VideoSource]
    let isFree: Bool
    let videoType: VideoType
    
    enum CodingKeys: String, CodingKey {
        case id
        case title
        case slug
        case description
        case thumbnail
        case duration
        case year
        case genres
        case sources
        case isFree = "is_free"
        case videoType = "video_type"
    }
    
    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        id = try container.decode(Int.self, forKey: .id)
        title = try container.decode(String.self, forKey: .title)
        slug = try container.decodeIfPresent(String.self, forKey: .slug) ?? ""
        description = try container.decodeIfPresent(String.self, forKey: .description) ?? ""
        thumbnail = try container.decodeIfPresent(String.self, forKey: .thumbnail)
        duration = try container.decodeIfPresent(Int.self, forKey: .duration)
        year = try container.decodeIfPresent(Int.self, forKey: .year)
        genres = (try? container.decodeIfPresent([Genre].self, forKey: .genres)) ?? []
        sources = (try? container.decodeIfPresent([VideoSource].self, forKey: .sources)) ?? []
        isFree = (try? container.decodeIfPresent(Bool.self, forKey: .isFree)) ?? true
        videoType = (try? container.decodeIfPresent(VideoType.self, forKey: .videoType)) ?? .movie
    }
    
    init(id: Int, title: String, slug: String, description: String, thumbnail: String?,
         duration: Int?, year: Int?, genres: [Genre], sources: [VideoSource],
         isFree: Bool, videoType: VideoType) {
        self.id = id
        self.title = title
        self.slug = slug
        self.description = description
        self.thumbnail = thumbnail
        self.duration = duration
        self.year = year
        self.genres = genres
        self.sources = sources
        self.isFree = isFree
        self.videoType = videoType
    }
    
    var formattedDuration: String {
        guard let duration = duration else { return "" }
        let minutes = duration / 60
        if minutes < 60 {
            return "\(minutes) min"
        } else {
            let hours = minutes / 60
            let remainingMinutes = minutes % 60
            return "\(hours)h \(remainingMinutes)m"
        }
    }
    
    var primarySource: VideoSource? {
        sources.first { $0.type == .hls } ?? sources.first
    }
}

extension Video: Hashable {
    static func == (lhs: Video, rhs: Video) -> Bool { lhs.id == rhs.id }
    func hash(into hasher: inout Hasher) { hasher.combine(id) }
}

struct VideoSource: Codable, Hashable {
    let url: String
    let type: SourceType
    let quality: String?
    let language: String?
    
    enum SourceType: String, Codable {
        case hls
        case mp4
        case youtube
        case vimeo
    }
}

enum VideoType: String, Codable {
    case movie
    case short
    case documentary
    case collection
}

struct Genre: Identifiable, Codable, Hashable {
    let id: Int
    let name: String
    let slug: String
    let count: Int?
    
    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        id = try container.decode(Int.self, forKey: .id)
        name = try container.decode(String.self, forKey: .name)
        slug = try container.decodeIfPresent(String.self, forKey: .slug) ?? ""
        count = try container.decodeIfPresent(Int.self, forKey: .count)
    }
    
    init(id: Int, name: String, slug: String, count: Int?) {
        self.id = id
        self.name = name
        self.slug = slug
        self.count = count
    }
    
    enum CodingKeys: String, CodingKey {
        case id, name, slug, count
    }
}

struct VideoRow: Identifiable {
    let id = UUID()
    let title: String
    let videos: [Video]
}
